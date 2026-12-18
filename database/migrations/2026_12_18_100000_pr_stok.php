<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PR Stok (RE request_pr_stok) dan Approval PR Stok Management (RE app_pr_stock), USULAN menunggu BA; belum ada di ERD to-be.
 * Sendigs menyimpan PR di tabel bersama material_planning_base_on_produksi (category 'pr stok'); Labmania memakai tabel sendiri pr_stok_header/detail.
 * Beda dari Sendigs: draf propose tidak disimpan di accessories (kolom accessories.request dkk tidak dipakai), nomor unik, FK fisik, satu tingkat approval (Management).
 * warehouse_stock dibuat minimal (stok per barang per gudang) sebagai sumber kolom Stock; pemiliknya modul stok/penerimaan yang belum ada.
 * Menu: pr_stok (sub-menu Purchase Request) dan approval_pr_stok_management (sub-menu Approval Non Operation). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('warehouse_stock')) {
            Schema::create('warehouse_stock', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_material');
                $t->unsignedInteger('id_gudang');
                $t->decimal('qty_stock', 16, 4)->default(0);
                $t->unique(['id_material', 'id_gudang']);
                $t->foreign('id_material')->references('id')->on('accessories')->restrictOnDelete();
                $t->foreign('id_gudang')->references('id')->on('warehouse')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('pr_stok_header')) {
            Schema::create('pr_stok_header', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('no_pengajuan', 20)->unique();
                $t->string('no_pr', 20)->unique();
                $t->unsignedInteger('id_category');
                $t->date('tgl_pr');
                $t->date('tgl_dibutuhkan');
                $t->string('tingkat_pr', 10)->default('normal');
                $t->decimal('qty_propose', 16, 2)->default(0);
                $t->decimal('nilai_budget', 20, 2)->default(0);
                $t->decimal('nilai_pengajuan', 20, 2)->default(0);
                $t->unsignedInteger('no_rev')->default(0);
                $t->integer('app_by')->nullable();
                $t->dateTime('app_date')->nullable();
                $t->text('catatan_app')->nullable();
                $t->integer('tolak_by')->nullable();
                $t->dateTime('tolak_date')->nullable();
                $t->text('alasan_tolak')->nullable();
                $t->integer('closed_by')->nullable();
                $t->dateTime('closed_date')->nullable();
                $t->text('alasan_close')->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->index(['created_by', 'closed_date']);
                $t->foreign('id_category')->references('id')->on('accessories_category')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('pr_stok_detail')) {
            Schema::create('pr_stok_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_pr_stok');
                $t->unsignedInteger('id_barang');
                $t->decimal('qty', 16, 2);
                $t->decimal('qty_pack', 16, 2)->default(0);
                $t->decimal('harga', 20, 2)->default(0);
                $t->decimal('kebutuhan', 16, 2)->default(0);
                $t->decimal('stok', 16, 4)->default(0);
                $t->string('status_app', 1)->default('N');
                $t->text('note')->nullable();
                $t->integer('app_by')->nullable();
                $t->dateTime('app_date')->nullable();
                $t->unique(['id_pr_stok', 'id_barang']);
                $t->foreign('id_pr_stok')->references('id')->on('pr_stok_header')->restrictOnDelete();
                $t->foreign('id_barang')->references('id')->on('accessories')->restrictOnDelete();
            });
        }
        $this->menus();
    }

    private function menus(): void
    {
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
        foreach ([['pr_stok', 'PR Stok', '/pr-stok', 2, 15, ['lihat', 'tambah', 'ubah', 'hapus']],
            ['approval_pr_stok_management', 'Approval PR Stok Management', '/pr-stok/approval', 3, 25, ['lihat', 'approve']]] as [$kode, $judul, $link, $kelompok, $urutan, $actions]) {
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
        foreach (['pr_stok_detail', 'pr_stok_header', 'warehouse_stock'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        foreach (['pr_stok_detail', 'pr_stok_header', 'warehouse_stock'] as $table) {
            Schema::dropIfExists($table);
        }
        $ids = DB::table('ms_menu')->whereIn('kode', ['pr_stok', 'approval_pr_stok_management'])->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
