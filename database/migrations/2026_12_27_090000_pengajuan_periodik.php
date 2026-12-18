<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Pengajuan Pembayaran Periodik dan Approval Pengajuan Periodik (tr_pengajuan_rutin, tr_pengajuan_rutin_detail, tr_pengajuan_rutin_log), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul pengajuan_rutin Sendigs. Satu batch (BP-YYMM-NNN) berisi banyak item (PI-YYYY-NNNNN); satu item = satu baris master ms_budget_rutin (Budget Periodik).
 * Nama tabel dan kolom inti mengikuti produksi Sendigs agar modul hilir (Request Payment sumber periodik, Payment) dan migrasi data nanti tetap cocok.
 * Beda dari produksi: departemen = ms_departemen (FK fisik, bukan HRIS), semua pelaku = id_user integer (Sendigs: id varchar(10) di header, nama di item), nominal decimal(20,2),
 * no_doc UNIQUE, satu item aktif per (master, periode) ditegakkan database lewat lock_key UNIQUE (Sendigs hanya dicek di aplikasi), pembatalan batch lunak dengan alasan (phase),
 * lampiran privat. Tidak dibawa: ms_periodik_counter (nomor dikunci lewat lockForUpdate), kolom jalur Request Payment lama (status, id_payment, sts_reject*, coa_bank, nilai_ppn).
 * item_status 2 (diproses Finance) dan 9 (ditolak Request Payment) dicadangkan untuk Request Payment sumber periodik yang belum ada di Labmania.
 * Menu: pengajuan_periodik (sub-menu baru Pembayaran Periodik, kelompok 10) dan approval_pengajuan_periodik (Approval Non Operation, kelompok 3). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const MENUS = [
        ['pengajuan_periodik', 'Pengajuan Pembayaran Periodik', '/pengajuan-periodik', 10, 10, ['lihat', 'tambah', 'ubah', 'hapus']],
        ['approval_pengajuan_periodik', 'Approval Pengajuan Periodik', '/approval/pengajuan-periodik', 3, 130, ['lihat', 'approve']],
    ];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('tr_pengajuan_rutin')) {
            Schema::create('tr_pengajuan_rutin', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('no_doc', 20)->unique();
                $t->string('tipe', 20)->default('rutin');
                $t->unsignedInteger('departement');
                $t->char('periode', 7);
                $t->date('tanggal_doc');
                $t->decimal('nilai_total', 20, 2)->default(0);
                $t->string('phase', 15)->default('aktif');
                $t->integer('closed_by')->nullable();
                $t->dateTime('closed_date')->nullable();
                $t->text('alasan_close')->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->index(['departement', 'phase']);
                $t->foreign('departement')->references('id')->on('ms_departemen')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('tr_pengajuan_rutin_detail')) {
            Schema::create('tr_pengajuan_rutin_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_pengajuan');
                $t->unsignedBigInteger('id_budget');
                $t->string('no_item', 20)->unique();
                $t->string('coa', 50);
                $t->string('nama', 500);
                $t->string('jadwal', 10)->nullable();
                $t->decimal('budget', 20, 2);
                $t->decimal('nilai', 20, 2);
                $t->string('keterangan', 500)->nullable();
                $t->string('doc_path', 255)->nullable();
                $t->string('doc_nama', 150)->nullable();
                $t->string('bank', 100);
                $t->string('no_rekening', 50);
                $t->string('nama_rekening', 100);
                $t->unsignedTinyInteger('item_status')->default(0);
                $t->text('item_reject_ket')->nullable();
                $t->integer('item_approved_by')->nullable();
                $t->dateTime('item_approved_date')->nullable();
                $t->string('revisi_dari', 20)->nullable();
                $t->string('diajukan_ulang_sebagai', 20)->nullable();
                $t->text('closed_note')->nullable();
                $t->integer('closed_by')->nullable();
                $t->dateTime('closed_at')->nullable();
                $t->string('lock_key', 40)->nullable()->unique();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->index('item_status');
                $t->index('id_budget');
                $t->index('revisi_dari');
                $t->index('id_pengajuan');
                $t->foreign('id_pengajuan')->references('id')->on('tr_pengajuan_rutin')->restrictOnDelete();
                $t->foreign('id_budget')->references('id')->on('ms_budget_rutin')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('tr_pengajuan_rutin_log')) {
            Schema::create('tr_pengajuan_rutin_log', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_pengajuan');
                $t->string('aksi', 25);
                $t->integer('actor')->nullable();
                $t->dateTime('date');
                $t->text('note')->nullable();
                $t->index('id_pengajuan');
                $t->foreign('id_pengajuan')->references('id')->on('tr_pengajuan_rutin')->restrictOnDelete();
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

    /** Tabel berisi data tidak dihapus agar riwayat tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $tables = ['tr_pengajuan_rutin_log', 'tr_pengajuan_rutin_detail', 'tr_pengajuan_rutin'];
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
