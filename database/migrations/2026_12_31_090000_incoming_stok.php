<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Incoming Stok (warehouse_adjustment, warehouse_adjustment_detail, warehouse_history, tr_cost_book; warehouse_stock diperluas), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul incoming_stok Sendigs. Penerimaan barang stok ke gudang dari dokumen Kasbon (PR stok) atau Pembelian Cash/Direct Payment (PR stok); simpan langsung menambah stok,
 * kartu stok, dan HPP moving average per gudang. Tanpa approval dan tanpa jurnal (seperti jalur Cash dan Kasbon Sendigs).
 * Beda dari produksi: qty diterima dilacak di warehouse_adjustment_detail (tipe + id_sumber_detail), bukan kolom qty_in di dokumen sumber; satuan konsisten lewat konversi; nomor dikunci + UNIQUE;
 * price_book dan warehouse_stock_per_day tidak dibawa. Menu: incoming_stok (sub-menu baru Warehouse Stock, kelompok 13). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const MENUS = [
        ['incoming_stok', 'Incoming Stok', '/incoming-stok', 13, 10, ['lihat', 'tambah']],
    ];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (Schema::hasTable('warehouse_stock')) {
            Schema::table('warehouse_stock', function (Blueprint $t) {
                foreach (['qty_booking', 'qty_rusak', 'begining', 'incoming', 'outgoing'] as $c) {
                    if (! Schema::hasColumn('warehouse_stock', $c)) {
                        $t->decimal($c, 20, 4)->default(0);
                    }
                }
                if (! Schema::hasColumn('warehouse_stock', 'updated_by')) {
                    $t->integer('updated_by')->nullable();
                    $t->dateTime('updated_date')->nullable();
                }
            });
        }
        if (! Schema::hasTable('warehouse_adjustment')) {
            Schema::create('warehouse_adjustment', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('kode_trans', 12)->unique();
                $t->date('tanggal');
                $t->string('category', 20)->default('incoming stok');
                $t->string('sumber', 10);
                $t->unsignedBigInteger('id_dokumen');
                $t->string('no_dokumen', 30);
                $t->string('no_pr', 30)->nullable();
                $t->unsignedInteger('id_gudang_ke');
                $t->string('pic', 100);
                $t->text('note')->nullable();
                $t->decimal('jumlah_mat', 20, 4)->default(0);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index(['category', 'tanggal']);
                $t->index(['sumber', 'id_dokumen']);
                $t->foreign('id_gudang_ke')->references('id')->on('warehouse')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('warehouse_adjustment_detail')) {
            Schema::create('warehouse_adjustment_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_adjustment');
                $t->string('kode_trans', 12);
                $t->unsignedInteger('id_material');
                $t->string('nm_material', 255);
                $t->string('tipe', 10);
                $t->unsignedBigInteger('id_sumber_detail');
                $t->decimal('qty_order', 20, 4);
                $t->decimal('qty_oke', 20, 4);
                $t->decimal('qty_gudang', 20, 4);
                $t->decimal('harga', 20, 4)->default(0);
                $t->string('unit', 30)->nullable();
                $t->string('keterangan', 255)->nullable();
                $t->index(['tipe', 'id_sumber_detail']);
                $t->index('id_adjustment');
                $t->foreign('id_adjustment')->references('id')->on('warehouse_adjustment')->restrictOnDelete();
                $t->foreign('id_material')->references('id')->on('accessories')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('warehouse_history')) {
            Schema::create('warehouse_history', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedInteger('id_material');
                $t->unsignedInteger('id_gudang');
                $t->string('no_trans', 20);
                $t->string('jenis', 20);
                $t->decimal('qty', 20, 4);
                $t->decimal('stok_sebelum', 20, 4);
                $t->decimal('stok_sesudah', 20, 4);
                $t->string('ket', 100)->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index(['id_material', 'id_gudang']);
                $t->index('no_trans');
                $t->foreign('id_material')->references('id')->on('accessories')->restrictOnDelete();
                $t->foreign('id_gudang')->references('id')->on('warehouse')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('tr_cost_book')) {
            Schema::create('tr_cost_book', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('no_costbook', 25)->unique();
                $t->unsignedInteger('id_material');
                $t->unsignedInteger('id_gudang');
                $t->date('tgl');
                $t->string('no_transaksi', 20);
                $t->string('jenis_transaksi', 30);
                $t->decimal('qty', 20, 4);
                $t->decimal('nilai_beli', 20, 4);
                $t->decimal('costbook', 20, 4);
                $t->decimal('value_transaksi', 20, 2);
                $t->decimal('value_neraca', 20, 2);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index(['id_material', 'id_gudang', 'id']);
                $t->foreign('id_material')->references('id')->on('accessories')->restrictOnDelete();
                $t->foreign('id_gudang')->references('id')->on('warehouse')->restrictOnDelete();
            });
        }
        $this->menus();
    }

    private function menus(): void
    {
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
        foreach (self::MENUS as [$kode, $judul, $link, $kelompok, $urutan, $actions]) {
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

    /** Tabel berisi data tidak dihapus agar riwayat stok tidak hilang tanpa disengaja; kolom tambahan warehouse_stock dibiarkan. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $tables = ['tr_cost_book', 'warehouse_history', 'warehouse_adjustment_detail', 'warehouse_adjustment'];
        foreach ($tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
        $ids = DB::table('ms_menu')->whereIn('kode', array_column(self::MENUS, 0))->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
