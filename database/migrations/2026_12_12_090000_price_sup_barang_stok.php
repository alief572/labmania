<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Price Supplier Barang Stok (pengajuan) dan Approval Harga Barang Stok, USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul Sendigs price_sup_barang_stok dan price_ref_barang_stok (specs_non_operation_cloning/docs/modules/...).
 * Nama tabel dan kolom mengikuti produksi Sendigs. Beda: utf8mb4, double menjadi decimal(16,6), tanpa ms_generate dan master_kurs.
 * Status dokumen: '0' Waiting Approval, '1' Approved, '2' Rejected. Riwayat harga (tr_price_history_log) ditulis saat approve/reject.
 * Menu: master_data.price_sup (Master Data Non Op) dan approval_price_barang_stok (Approval). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const TABLES = ['tr_price_history_log', 'tr_price_sup_barang_stok_files', 'tr_price_sup_barang_stok_detail', 'tr_price_sup_barang_stok_header'];

    private const PRICES = ['price_ref_before', 'price_ref_high_before', 'price_ref_usd_before', 'price_ref_high_usd_before',
        'price_ref_new', 'price_ref_high_new', 'price_ref_new_usd', 'price_ref_high_new_usd'];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('tr_price_sup_barang_stok_header')) {
            Schema::create('tr_price_sup_barang_stok_header', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('no_doc', 50)->unique();
                $t->date('tanggal_doc');
                $t->integer('id_category')->nullable();
                $t->decimal('kurs', 16, 4)->nullable()->default(1);
                $t->text('note')->nullable();
                $t->string('status', 1)->default('0');
                foreach (['created', 'updated', 'approved', 'rejected'] as $p) {
                    $t->integer($p.'_by')->nullable();
                    $t->dateTime($p.'_date')->nullable();
                }
                $t->text('rejected_reason')->nullable();
                $t->index('status');
            });
        }
        if (! Schema::hasTable('tr_price_sup_barang_stok_detail')) {
            Schema::create('tr_price_sup_barang_stok_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('no_doc', 50)->index();
                $t->integer('id_category');
                $t->integer('id_barang')->index();
                foreach (self::PRICES as $c) {
                    $t->decimal($c, 16, 6)->nullable()->default(0);
                }
                $t->integer('expired')->nullable()->default(1);
                $t->text('note')->nullable();
                $t->string('status', 1)->nullable()->default('0');
                $t->decimal('price_ref_use_after', 16, 6)->nullable()->default(0);
                $t->decimal('price_ref_use_after_usd', 16, 6)->nullable()->default(0);
                $t->integer('price_ref_expired_use_after')->nullable()->default(1);
            });
        }
        if (! Schema::hasTable('tr_price_sup_barang_stok_files')) {
            Schema::create('tr_price_sup_barang_stok_files', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('no_doc', 50)->index();
                $t->string('file_name', 255);
                $t->string('file_path', 255);
                $t->string('file_type', 50)->nullable();
                $t->integer('file_size')->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
            });
        }
        if (! Schema::hasTable('tr_price_history_log')) {
            Schema::create('tr_price_history_log', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('no_doc', 50)->index();
                $t->integer('id_category')->index();
                $t->integer('id_barang')->index();
                foreach (self::PRICES as $c) {
                    $t->decimal($c, 16, 6)->nullable()->default(0);
                }
                $t->decimal('kurs', 16, 4)->nullable()->default(1);
                $t->integer('expired')->nullable()->default(1);
                $t->string('action', 10);
                $t->text('note')->nullable();
                $t->text('rejected_reason')->nullable();
                $t->integer('created_by')->nullable();
                $t->integer('processed_by')->nullable();
                $t->dateTime('processed_date')->index();
            });
        }
        $this->menu('master_data.price_sup', 'Price Supplier Barang Stok', '/master/price-sup', 'm_master_data_non_op', 60, ['lihat', 'tambah', 'ubah', 'hapus']);
        $this->menu('approval_price_barang_stok', 'Approval Harga Barang Stok', '/approval/price-sup', 'm_approval', null, ['lihat', 'approve']);
    }

    private function menu(string $kode, string $judul, string $link, string $parentCode, ?int $urutan, array $actions): void
    {
        $parent = DB::table('ms_menu')->where('kode', $parentCode)->value('id') ?? 0;
        if (! DB::table('ms_menu')->where('kode', $kode)->exists()) {
            DB::table('ms_menu')->insert(['kode' => $kode, 'judul' => $judul, 'link' => $link, 'parent_id' => $parent, 'kelompok' => 1,
                'urutan' => $urutan ?? (int) DB::table('ms_menu')->where('parent_id', $parent)->max('urutan') + 10, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', $kode)->value('id');
        foreach ($actions as $aksi) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
        $ids = DB::table('ms_menu')->whereIn('kode', ['master_data.price_sup', 'approval_price_barang_stok'])->pluck('id');
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
