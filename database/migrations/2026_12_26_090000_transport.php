<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Transportasi (transport_input, transport_pengajuan, transport_pengajuan_log), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul expense Sendigs, menu Input Transportasi, Pengajuan Transportasi, List Transportasi, dan Approval Transportasi (tr_transport + tr_transport_req).
 * Format nomor TD-YYYY-NNNNN (input) dan RQ-YYYY-NNNNN (pengajuan) dipertahankan; Sendigs memakai 4 digit.
 * Pengajuan Biaya Labmania terikat ke Penjualan Program (id_penjualan wajib), jadi modul ini berdiri sendiri dan tidak menyentuhnya.
 * Beda dari produksi: status pengajuan eksplisit di kolom phase (menggantikan status + sts_* + st_reject), input terikat ke pengajuan lewat FK id_pengajuan (Sendigs: teks no_req),
 * nominal decimal(20,2) (Sendigs decimal(20,0)), KM integer (Sendigs varchar), no_doc UNIQUE, total dihitung server, riwayat keputusan di transport_pengajuan_log, bukti privat.
 * Tidak dibawa: Request Payment/Payment transportasi (status Selesai, req_payment), jurnal, doc_file_2, jalur management yang mati.
 * Menu: transport_input, transport_pengajuan, transport_list (sub-menu baru Transportasi, kelompok 9) dan approval_transport (Approval Non Operation, kelompok 3). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const MENUS = [
        ['transport_input', 'Input Transportasi', '/transport', 9, 10, ['lihat', 'tambah', 'ubah', 'hapus']],
        ['transport_pengajuan', 'Pengajuan Transportasi', '/transport-pengajuan', 9, 20, ['lihat', 'tambah', 'ubah', 'hapus']],
        ['transport_list', 'List Transportasi', '/transport-pengajuan/semua', 9, 30, ['lihat']],
        ['approval_transport', 'Approval Transportasi', '/approval/transport', 3, 120, ['lihat', 'approve']],
    ];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('transport_pengajuan')) {
            Schema::create('transport_pengajuan', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('no_doc', 20)->unique();
                $t->date('tgl_doc');
                $t->date('date1');
                $t->date('date2');
                $t->string('bank', 100);
                $t->string('no_rekening', 50);
                $t->string('nama_rekening', 100);
                $t->decimal('total', 20, 2)->default(0);
                $t->unsignedInteger('jumlah_input')->default(0);
                $t->string('phase', 25)->default('menunggu_finance');
                $t->integer('app_finance_by')->nullable();
                $t->dateTime('app_finance_date')->nullable();
                $t->text('catatan_finance')->nullable();
                $t->integer('tolak_by')->nullable();
                $t->dateTime('tolak_date')->nullable();
                $t->text('tolak_alasan')->nullable();
                $t->integer('closed_by')->nullable();
                $t->dateTime('closed_date')->nullable();
                $t->text('alasan_close')->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->index(['phase', 'created_by']);
            });
        }
        if (! Schema::hasTable('transport_input')) {
            Schema::create('transport_input', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('no_doc', 20)->unique();
                $t->date('tgl_doc');
                $t->string('nopol', 15);
                $t->unsignedInteger('km_awal');
                $t->unsignedInteger('km_akhir');
                $t->string('rute', 150);
                $t->string('keperluan', 255);
                $t->decimal('bensin', 20, 2)->default(0);
                $t->decimal('tol', 20, 2)->default(0);
                $t->decimal('parkir', 20, 2)->default(0);
                $t->decimal('lainnya', 20, 2)->default(0);
                $t->decimal('total', 20, 2)->default(0);
                $t->string('coa', 45);
                $t->string('nm_coa', 255);
                $t->string('keterangan', 250)->nullable();
                $t->string('bukti_path', 255);
                $t->string('bukti_nama', 150);
                $t->unsignedBigInteger('id_pengajuan')->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->index(['created_by', 'tgl_doc']);
                $t->index('id_pengajuan');
                $t->foreign('id_pengajuan')->references('id')->on('transport_pengajuan')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('transport_pengajuan_log')) {
            Schema::create('transport_pengajuan_log', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_pengajuan');
                $t->string('aksi', 25);
                $t->integer('actor')->nullable();
                $t->dateTime('date');
                $t->text('note')->nullable();
                $t->index('id_pengajuan');
                $t->foreign('id_pengajuan')->references('id')->on('transport_pengajuan')->restrictOnDelete();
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
        $tables = ['transport_pengajuan_log', 'transport_input', 'transport_pengajuan'];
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
