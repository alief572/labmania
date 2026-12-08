<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Stock Category (accessories_category) dan Stock Master (accessories), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul Sendigs accessories_category dan accessories (specs_non_operation_cloning/docs/modules/stock_category, stock_master).
 * Nama tabel dan kolom mengikuti produksi Sendigs agar modul hilir (request_pr_stok, price_sup/ref_barang_stok) dan migrasi data nanti tetap cocok.
 * Beda dari produksi: utf8mb4 (bukan latin1) dan kolom double dibuat decimal; tanpa FK fisik (id_category, id_unit, id_unit_gudang dijaga server).
 * Kolom harga referensi, permintaan PR, dan approval harga dibuat tetapi TIDAK ditulis modul ini; pemiliknya modul hilir yang belum ada.
 * Menu: master_data.stock_category dan master_data.stock_master di bawah header m_master_data_non_op. Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const MENUS = [
        ['master_data.stock_category', 'Stock Category', '/master/stock-category', 30],
        ['master_data.stock_master', 'Stock Master', '/master/stock-master', 40],
    ];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('accessories_category')) {
            Schema::create('accessories_category', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('nm_category', 100)->nullable();
                $t->text('description')->nullable();
                $this->audit($t);
                $t->string('outgoing', 255)->nullable()->default('general');
                $t->integer('id_gudang')->nullable();
                $t->index('deleted_date');
            });
        }
        if (! Schema::hasTable('accessories')) {
            Schema::create('accessories', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->integer('id_category')->nullable();
                $t->string('id_stock', 100)->nullable();
                $t->string('stock_name', 100)->nullable();
                $t->string('trade_name', 100)->nullable();
                $t->string('brand', 100)->nullable();
                $t->string('spec', 255)->nullable();
                $t->integer('id_unit_gudang')->nullable();
                $t->decimal('konversi', 9, 2)->default(1);
                $t->integer('id_unit')->nullable();
                $t->decimal('min_stok', 16, 4)->nullable();
                $t->decimal('max_stok', 16, 4)->nullable();
                $t->decimal('min_order', 20, 2)->default(0);
                $t->string('status', 1)->nullable()->default('1');
                $this->audit($t);
                // Harga referensi dan persetujuan harga (price_ref_barang_stok); tidak ditulis modul ini.
                foreach (['price_ref', 'price_ref_high', 'price_ref_high_usd', 'price_ref_usd'] as $c) {
                    $t->decimal($c, 16, 6)->nullable();
                }
                $t->date('price_ref_date')->nullable();
                $t->integer('price_ref_expired')->nullable();
                $t->text('note')->nullable();
                $t->text('upload_file')->nullable();
                $t->string('status_app', 1)->nullable()->default('N');
                $t->integer('app_by')->nullable();
                $t->dateTime('app_date')->nullable();
                foreach (['price_ref_new', 'price_ref_high_new', 'price_ref_high_new_usd', 'price_ref_new_usd'] as $c) {
                    $t->decimal($c, 16, 6)->nullable();
                }
                $t->date('price_ref_new_date')->nullable();
                $t->integer('price_ref_new_expired')->nullable();
                $t->text('status_reject')->nullable();
                $t->decimal('price_ref_use', 16, 6)->nullable();
                $t->decimal('price_ref_use_usd', 16, 6)->nullable();
                $t->date('price_ref_date_use')->nullable();
                $t->integer('price_ref_expired_use')->nullable();
                $t->integer('id_kurs')->nullable();
                $t->decimal('kurs', 16, 6)->nullable();
                // Permintaan PR stok (request_pr_stok); tidak ditulis modul ini.
                $t->decimal('request', 16, 2)->nullable();
                $t->decimal('request_pack', 16, 2)->nullable();
                $t->date('tgl_dibutuhkan')->nullable();
                $t->string('spec_pr', 255)->nullable();
                $t->string('info_pr', 255)->nullable();
                $t->string('no_coa', 100)->nullable();
                $t->text('nm_coa')->nullable();
                $t->index('id_category');
                $t->index('id_stock');
                $t->index('deleted_date');
            });
        }
        $this->menus();
    }

    private function audit(Blueprint $t): void
    {
        foreach (['created', 'updated', 'deleted'] as $p) {
            $t->integer($p.'_by')->nullable();
            $t->dateTime($p.'_date')->nullable();
        }
    }

    private function menus(): void
    {
        $parent = DB::table('ms_menu')->where('kode', 'm_master_data_non_op')->value('id') ?? 0;
        foreach (self::MENUS as [$kode, $judul, $link, $urutan]) {
            if (! DB::table('ms_menu')->where('kode', $kode)->exists()) {
                DB::table('ms_menu')->insert(['kode' => $kode, 'judul' => $judul, 'link' => $link, 'parent_id' => $parent, 'kelompok' => 1,
                    'urutan' => $urutan, 'aktif' => 1, 'sistem' => 0]);
            }
            $id = (int) DB::table('ms_menu')->where('kode', $kode)->value('id');
            foreach (['lihat', 'tambah', 'ubah', 'hapus'] as $aksi) {
                DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
            }
        }
    }

    /** Tabel berisi data tidak dihapus agar riwayat tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (['accessories', 'accessories_category'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        Schema::dropIfExists('accessories');
        Schema::dropIfExists('accessories_category');
        $ids = DB::table('ms_menu')->whereIn('kode', array_column(self::MENUS, 0))->pluck('id');
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
