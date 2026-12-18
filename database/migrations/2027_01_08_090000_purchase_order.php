<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Purchase Order (PO), Master Supplier, Approval PO, dan Closed PO, USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul purchase_order, approval_po, closed_po Sendigs. Sumber PO: PR Stok, PR Departemen, PR Asset bermetode pembelian PO.
 * Menu (hak TIDAK diberikan otomatis): master_data.supplier (Master Data Non Op); purchase_order dan closed_po (Purchase Order (PO)); approval_po (Approval Non Op).
 */
return new class extends Migration
{
    // kode menu => [judul, link, modul induk, urutan, aksi]
    private const MENUS = [
        'master_data.supplier' => ['Master Supplier', '/master-supplier', 'm_non_op_master_data', 90, ['lihat', 'tambah', 'ubah']],
        'purchase_order' => ['Purchase Order', '/purchase-order', 'm_non_op_purchase_order', 20, ['lihat', 'tambah', 'ubah']],
        'closed_po' => ['Closed PO', '/closed-po', 'm_non_op_purchase_order', 30, ['lihat']],
        'approval_po' => ['Approval PO', '/approval-po', 'm_non_op_approval', 90, ['lihat', 'approve']],
    ];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');

        if (! Schema::hasTable('ms_supplier')) {
            Schema::create('ms_supplier', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('kode', 12)->unique();
                $t->string('nama', 150)->unique();
                $t->string('kontak', 100)->nullable();
                $t->string('alamat', 500)->nullable();
                $t->string('telepon', 50)->nullable();
                $t->string('email', 150)->nullable();
                $t->string('npwp', 40)->nullable();
                $t->string('aktif', 1)->default('Y');
                $this->audit($t);
            });
        }
        if (! Schema::hasTable('tr_purchase_order')) {
            Schema::create('tr_purchase_order', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('no_po', 12)->unique();
                $t->string('no_surat', 25)->unique();
                $t->date('tanggal');
                $t->string('jenis', 12);
                $t->unsignedInteger('id_supplier');
                $t->string('supplier_nama', 150);
                $t->string('supplier_alamat', 500)->nullable();
                $t->string('departemen', 500)->nullable();
                $t->string('loi', 6);
                $t->string('mata_uang', 3);
                $t->decimal('kurs', 16, 4)->default(1);
                $t->string('term', 150)->nullable();
                $t->date('tanggal_diharapkan')->nullable();
                $t->text('keterangan')->nullable();
                foreach (['subtotal', 'total_diskon', 'total_ppn', 'biaya_kirim', 'grand_total'] as $c) {
                    $t->decimal($c, 20, 2)->default(0);
                }
                $t->string('status', 10)->default('menunggu');
                $t->unsignedInteger('revisi')->default(0);
                $t->integer('app_by')->nullable();
                $t->dateTime('app_date')->nullable();
                $t->integer('tolak_by')->nullable();
                $t->dateTime('tolak_date')->nullable();
                $t->text('alasan_tolak')->nullable();
                $t->integer('closed_by')->nullable();
                $t->dateTime('closed_date')->nullable();
                $t->text('alasan_close')->nullable();
                // 1 = sisa qty yang belum diterima dilepas kembali ke PR saat close.
                $t->boolean('sisa_dilepas')->default(false);
                $this->audit($t);
                $t->foreign('id_supplier')->references('id')->on('ms_supplier')->restrictOnDelete();
                $t->index(['status', 'closed_date']);
                $t->index('tanggal');
            });
        }
        if (! Schema::hasTable('tr_purchase_order_detail')) {
            Schema::create('tr_purchase_order_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_po');
                $t->unsignedInteger('id_pr_header');
                $t->unsignedInteger('id_pr_detail');
                $t->string('no_pr', 20);
                $t->unsignedInteger('id_material')->nullable();
                $t->string('kode', 50)->nullable();
                $t->string('nama', 255);
                $t->string('deskripsi', 500)->nullable();
                $t->string('unit', 100)->nullable();
                $t->string('unit_packing', 100)->nullable();
                $t->decimal('konversi', 16, 4)->default(1);
                $t->decimal('qty_pr', 16, 2);
                $t->decimal('qty', 16, 2);
                $t->decimal('harga', 20, 2);
                $t->decimal('harga_acuan', 20, 2)->nullable();
                $t->decimal('disc_persen', 7, 2)->default(0);
                $t->decimal('disc_nilai', 20, 2)->default(0);
                $t->string('ppn', 1)->default('N');
                $t->decimal('ppn_persen', 5, 2)->default(0);
                $t->decimal('ppn_nilai', 20, 2)->default(0);
                $t->decimal('total', 20, 2);
                // Harga satuan untuk HPP: setelah diskon dikali kurs, tanpa PPN dan biaya kirim.
                $t->decimal('harga_hpp', 20, 4)->default(0);
                $t->string('note', 500)->nullable();
                $t->foreign('id_po')->references('id')->on('tr_purchase_order')->restrictOnDelete();
                $t->index('id_pr_detail');
                $t->index('id_pr_header');
            });
        }
        if (! Schema::hasTable('tr_purchase_order_top')) {
            Schema::create('tr_purchase_order_top', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_po');
                $t->string('group_top', 20);
                $t->decimal('persen', 7, 2);
                $t->decimal('nilai', 20, 2);
                $t->string('keterangan', 255)->nullable();
                $t->foreign('id_po')->references('id')->on('tr_purchase_order')->restrictOnDelete();
                $t->index('id_po');
            });
        }
        $this->menus();
    }

    private function audit(Blueprint $t): void
    {
        $t->integer('created_by')->nullable();
        $t->dateTime('created_date')->nullable();
        $t->integer('updated_by')->nullable();
        $t->dateTime('updated_date')->nullable();
    }

    private function menus(): void
    {
        foreach (self::MENUS as $kode => [$judul, $link, $induk, $urutan, $aksi]) {
            if (! DB::table('ms_menu')->where('kode', $kode)->exists()) {
                $parent = DB::table('ms_menu')->where('kode', $induk)->value('id') ?? DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
                DB::table('ms_menu')->insert(['kode' => $kode, 'judul' => $judul, 'link' => $link, 'parent_id' => $parent, 'kelompok' => 1, 'urutan' => $urutan, 'aktif' => 1, 'sistem' => 0]);
            }
            $id = (int) DB::table('ms_menu')->where('kode', $kode)->value('id');
            foreach ($aksi as $a) {
                DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $a]);
            }
        }
    }

    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania', 500, 'Rollback ditolak pada db_labmania.');
        foreach (['tr_purchase_order', 'ms_supplier'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        $ids = DB::table('ms_menu')->whereIn('kode', array_keys(self::MENUS))->pluck('id');
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
        foreach (['tr_purchase_order_top', 'tr_purchase_order_detail', 'tr_purchase_order', 'ms_supplier'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
