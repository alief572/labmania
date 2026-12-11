<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Alokasi rekening koran bank (tr_alokasi, tr_alokasi_detail, tr_alokasi_split, log_alokasi_history), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul alokasi Sendigs. Pengguna mengunggah CSV rekening koran (BCA dan OCBC); tiap baris di-split ke jenis alokasi 1-8
 * (1 Penerimaan Piutang, 2 Unlocated, 3 Pengembalian Kasbon, 4 Mutasi, 5 Transaksi Bank, 6 Pembayaran, 7 Alokasi Kalibrasi, 8 Deposit). Alokasi tidak menjurnal dan tidak punya approval.
 * Beda dari produksi: id integer (header punya no_alokasi UNIQUE), nominal decimal(20,2), pelaku id_user integer, sts tinyint (Sendigs: enum('0'..'7') yang ditulis '8' sehingga terpotong),
 * berkas CSV privat dengan hash, hash baris untuk peringatan duplikat, FK ke ms_bank, split terikat FK ke baris. Satu entitas tanpa company.
 * Menu: sub-menu baru Penerimaan (kelompok 12 Non Operation). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const MENUS = [
        ['alokasi', 'Alokasi', '/alokasi', 12, 10, ['lihat', 'tambah', 'ubah']],
        ['alokasi_pengembalian_kasbon', 'Alokasi Pengembalian Kasbon', '/alokasi/pengembalian-kasbon', 12, 20, ['lihat']],
        ['alokasi_mutasi', 'Alokasi Mutasi', '/alokasi/mutasi', 12, 30, ['lihat']],
        ['alokasi_transaksi_bank', 'Alokasi Transaksi Bank', '/alokasi/transaksi-bank', 12, 40, ['lihat']],
        ['alokasi_pembayaran', 'Alokasi Pembayaran', '/alokasi/pembayaran', 12, 50, ['lihat']],
        ['alokasi_kalibrasi', 'Alokasi Kalibrasi', '/alokasi/kalibrasi', 12, 60, ['lihat']],
        ['historical_alokasi', 'Historical Alokasi', '/alokasi/historical', 12, 70, ['lihat']],
    ];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('tr_alokasi')) {
            Schema::create('tr_alokasi', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('no_alokasi', 20)->unique();
                $t->unsignedInteger('id_bank');
                $t->string('account_no', 50)->nullable();
                $t->date('tanggal_from')->nullable();
                $t->date('tanggal_to')->nullable();
                $t->decimal('saldo_awal', 20, 2)->default(0);
                $t->decimal('total_debit', 20, 2)->default(0);
                $t->decimal('total_credit', 20, 2)->default(0);
                $t->decimal('saldo_akhir', 20, 2)->default(0);
                $t->string('status', 10)->default('open');
                $t->string('file_path', 255)->nullable();
                $t->string('file_nama', 150)->nullable();
                $t->char('file_hash', 64)->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index('file_hash');
                $t->index(['id_bank', 'status']);
                $t->foreign('id_bank')->references('id')->on('ms_bank')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('tr_alokasi_detail')) {
            Schema::create('tr_alokasi_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_alokasi');
                $t->unsignedInteger('id_bank');
                $t->date('tanggal_transaksi')->nullable();
                $t->text('keterangan')->nullable();
                $t->string('cabang', 100)->nullable();
                $t->decimal('nominal_debit', 20, 2)->default(0);
                $t->decimal('nominal_kredit', 20, 2)->default(0);
                $t->decimal('saldo', 20, 2)->default(0);
                $t->string('reference_no', 100)->nullable();
                $t->string('cheque_no', 100)->nullable();
                $t->unsignedTinyInteger('sts')->default(0);
                $t->string('sumber', 10)->default('upload');
                $t->char('row_hash', 64)->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index(['id_bank', 'tanggal_transaksi']);
                $t->index('row_hash');
                $t->index(['id_alokasi', 'sts']);
                $t->foreign('id_alokasi')->references('id')->on('tr_alokasi')->restrictOnDelete();
                $t->foreign('id_bank')->references('id')->on('ms_bank')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('tr_alokasi_split')) {
            Schema::create('tr_alokasi_split', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_detail');
                $t->unsignedTinyInteger('jenis');
                $t->decimal('nominal', 20, 2);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index(['id_detail', 'jenis']);
                $t->index('jenis');
                $t->foreign('id_detail')->references('id')->on('tr_alokasi_detail')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('log_alokasi_history')) {
            Schema::create('log_alokasi_history', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_detail');
                $t->string('aksi', 30);
                $t->text('deskripsi')->nullable();
                $t->integer('actor')->nullable();
                $t->dateTime('date');
                $t->index('id_detail');
                $t->foreign('id_detail')->references('id')->on('tr_alokasi_detail')->restrictOnDelete();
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

    /** Tabel berisi data tidak dihapus agar riwayat rekening koran tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $tables = ['log_alokasi_history', 'tr_alokasi_split', 'tr_alokasi_detail', 'tr_alokasi'];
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
