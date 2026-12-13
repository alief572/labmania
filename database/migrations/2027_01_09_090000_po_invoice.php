<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Receive Invoice PO (tagihan supplier per termin TOP), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul purchase_order_payment Sendigs dan jurnal terima barang di incoming_stok Sendigs.
 * Menu po_invoice (lihat, tambah, ubah = batal) di Purchase Order (PO); hak TIDAK diberikan otomatis. Rekening supplier ditambahkan ke ms_supplier.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        abort_unless(Schema::hasTable('tr_purchase_order') && Schema::hasTable('ms_supplier'), 500, 'Migrasi Purchase Order harus dijalankan lebih dulu.');

        foreach (['bank' => 100, 'no_rekening' => 80, 'nama_rekening' => 160] as $column => $length) {
            if (! Schema::hasColumn('ms_supplier', $column)) {
                Schema::table('ms_supplier', fn (Blueprint $t) => $t->string($column, $length)->nullable());
            }
        }
        if (! Schema::hasTable('tr_po_invoice')) {
            Schema::create('tr_po_invoice', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('no_invoice', 20)->unique();
                $t->unsignedInteger('id_po');
                $t->unsignedInteger('id_top')->nullable();
                $t->string('group_top', 20);
                $t->decimal('persen', 7, 2);
                $t->date('tgl_terima');
                $t->date('tgl_invoice');
                $t->string('no_invoice_supplier', 100);
                $t->string('no_faktur_pajak', 50)->nullable();
                $t->date('tgl_faktur_pajak')->nullable();
                $t->decimal('dpp', 20, 2);
                $t->decimal('ppn', 20, 2);
                $t->decimal('total', 20, 2);
                // Porsi DPP yang dijurnal ke Uang Muka (negatif = uang muka dibalik) dan ke Hutang Belum Ditagih.
                $t->decimal('jurnal_um', 20, 2)->default(0);
                $t->decimal('jurnal_belum_tagih', 20, 2)->default(0);
                $t->string('bank', 100);
                $t->string('no_rekening', 80);
                $t->string('nama_rekening', 160);
                $t->string('file_path', 255)->nullable();
                $t->string('file_nama', 150)->nullable();
                $t->string('keterangan', 500)->nullable();
                $t->string('status', 6)->default('aktif');
                // Kunci termin untuk invoice aktif (null bila batal): satu termin hanya satu invoice aktif.
                $t->string('kunci', 30)->nullable()->unique();
                $t->integer('batal_by')->nullable();
                $t->dateTime('batal_date')->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->foreign('id_po')->references('id')->on('tr_purchase_order')->restrictOnDelete();
                $t->index(['id_po', 'status']);
            });
        }
        if (! Schema::hasTable('tr_po_receipt_jurnal')) {
            Schema::create('tr_po_receipt_jurnal', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_po')->index();
                $t->string('kode_trans', 20)->unique();
                $t->decimal('nilai', 20, 2);
                $t->decimal('uang_muka', 20, 2)->default(0);
                $t->decimal('belum_tagih', 20, 2)->default(0);
                $t->foreign('id_po')->references('id')->on('tr_purchase_order')->restrictOnDelete();
            });
        }

        if (! DB::table('ms_menu')->where('kode', 'po_invoice')->exists()) {
            $parent = DB::table('ms_menu')->where('kode', 'm_non_op_purchase_order')->value('id') ?? DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
            DB::table('ms_menu')->insert(['kode' => 'po_invoice', 'judul' => 'Receive Invoice', 'link' => '/receive-invoice', 'parent_id' => $parent, 'kelompok' => 1, 'urutan' => 40, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', 'po_invoice')->value('id');
        foreach (['lihat', 'tambah', 'ubah'] as $aksi) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania', 500, 'Rollback ditolak pada db_labmania.');
        foreach (['tr_po_invoice', 'tr_po_receipt_jurnal'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        $id = DB::table('ms_menu')->where('kode', 'po_invoice')->value('id');
        foreach (['ms_user_akses', 'ms_group_akses', 'ms_menu_aksi'] as $t) {
            DB::table($t)->where('id_menu', $id)->delete();
        }
        DB::table('ms_menu')->where('id', $id)->delete();
        Schema::dropIfExists('tr_po_invoice');
        Schema::dropIfExists('tr_po_receipt_jurnal');
    }
};
