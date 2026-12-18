<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Master Gudang (warehouse) dan Budget Stock (budget_rutin_header/detail), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku Budget Stock: RE modul budget_rutin Sendigs (specs_non_operation_cloning/docs/modules/budget_rutin, BR-BR-01..13).
 * Nama tabel dan kolom budget mengikuti produksi Sendigs agar modul hilir (request_pr_stok) dan migrasi data nanti tetap cocok.
 * Master Gudang tidak punya spec RE di Sendigs: dibuat minimal (kode, nama, jenis, status). Kolom desc menjadi jenis karena desc kata cadangan SQL.
 * Beda dari produksi: satu header per gudang (unique id_warehouse) dibuat otomatis saat simpan pertama, FK fisik id_barang, kode BUDyymmNNN.
 * Menu: master_data.warehouse (sub-menu Master Data Non Op) dan budget_stock (sub-menu Purchase Request). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('warehouse')) {
            Schema::create('warehouse', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('kd_gudang', 10)->nullable();
                $t->string('nm_gudang', 100);
                $t->string('jenis', 20)->default('stok');
                $t->string('status', 1)->default('Y');
                foreach (['created', 'updated', 'deleted'] as $p) {
                    $t->integer($p.'_by')->nullable();
                    $t->dateTime($p.'_date')->nullable();
                }
                $t->index('deleted_date');
            });
        }
        if (! Schema::hasTable('budget_rutin_header')) {
            Schema::create('budget_rutin_header', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->string('code_budget', 10)->primary();
                $t->unsignedInteger('id_warehouse')->unique();
                $t->date('tanggal')->nullable();
                $t->unsignedInteger('rev')->default(0);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_on')->nullable();
                $t->integer('modified_by')->nullable();
                $t->dateTime('modified_on')->nullable();
                $t->foreign('id_warehouse')->references('id')->on('warehouse')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('budget_rutin_detail')) {
            Schema::create('budget_rutin_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('code_budget', 10);
                $t->unsignedInteger('id_barang');
                $t->decimal('kebutuhan_month', 9, 2)->default(0);
                $t->string('satuan', 20)->nullable();
                $t->text('keterangan')->nullable();
                $t->decimal('price_reference', 20, 2)->default(0);
                $t->decimal('total_price', 20, 2)->default(0);
                $t->unique(['code_budget', 'id_barang']);
                $t->index('id_barang');
                $t->foreign('code_budget')->references('code_budget')->on('budget_rutin_header')->restrictOnDelete();
                $t->foreign('id_barang')->references('id')->on('accessories')->restrictOnDelete();
            });
        }
        $this->menus();
    }

    private function menus(): void
    {
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
        foreach ([['master_data.warehouse', 'Master Gudang', '/master/warehouse', 4, 80, ['lihat', 'tambah', 'ubah', 'hapus']],
            ['budget_stock', 'Budget Stock', '/budget-stock', 2, 20, ['lihat', 'ubah']]] as [$kode, $judul, $link, $kelompok, $urutan, $actions]) {
            if (! DB::table('ms_menu')->where('kode', $kode)->exists()) {
                DB::table('ms_menu')->insert(['kode' => $kode, 'judul' => $judul, 'link' => $link, 'parent_id' => $target, 'kelompok' => $kelompok,
                    'urutan' => $urutan, 'aktif' => 1, 'sistem' => 0]);
            }
            $id = (int) DB::table('ms_menu')->where('kode', $kode)->value('id');
            foreach ($actions as $aksi) {
                DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
            }
        }
    }

    /** Tabel berisi data tidak dihapus agar riwayat tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (['budget_rutin_detail', 'budget_rutin_header', 'warehouse'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        foreach (['budget_rutin_detail', 'budget_rutin_header', 'warehouse'] as $table) {
            Schema::dropIfExists($table);
        }
        $ids = DB::table('ms_menu')->whereIn('kode', ['master_data.warehouse', 'budget_stock'])->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
