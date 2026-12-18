<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Jurnal All dan Report Jurnal All (tr_jurnal_postings, indeks tr_jurnal), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul jurnal_all dan report_jurnal_all Sendigs: antrean posting jurnal staging (tr_jurnal sts 0) ke DB GL (javh/jarh/japh + jurnal) dan laporan jurnal yang sudah diposting.
 * Migrasi ini hanya menyentuh DB utama; baris counter GL disiapkan terpisah lewat `php artisan gl:setup-jurnal`. Tanpa revisi dan tanpa jurnal manual.
 * Menu: jurnal_all (lihat, ubah = Posting) dan report_jurnal_all (lihat), sub-menu baru Accounting (kelompok 14). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const MENUS = [
        ['jurnal_all', 'Jurnal All', '/jurnal-all', 14, 10, ['lihat', 'ubah']],
        ['report_jurnal_all', 'Report Jurnal All', '/report-jurnal-all', 14, 20, ['lihat']],
    ];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        abort_unless(Schema::hasTable('tr_jurnal'), 500, 'tr_jurnal belum ada; jalankan migrasi Payment lebih dulu.');
        if (! Schema::hasTable('tr_jurnal_postings')) {
            Schema::create('tr_jurnal_postings', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('jenis_transaksi', 50);
                $t->string('no_transaksi', 50);
                $t->string('tipe', 3);
                $t->string('no_accounting', 25);
                $t->unsignedInteger('jumlah_baris');
                $t->decimal('total_debit', 20, 2);
                $t->dateTime('posted_at');
                $t->integer('posted_by')->nullable();
                $t->string('posted_by_name', 191)->nullable();
                $t->unique(['jenis_transaksi', 'no_transaksi']);
                $t->index('no_accounting');
            });
        }
        try {
            Schema::table('tr_jurnal', fn (Blueprint $t) => $t->index(['jenis_transaksi', 'sts', 'tgl_jurnal'], 'tr_jurnal_jenis_sts_tgl'));
        } catch (Throwable) {
            // indeks sudah ada
        }
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
        foreach (self::MENUS as [$kode, $judul, $link, $kelompok, $urutan, $actions]) {
            if (! DB::table('ms_menu')->where('kode', $kode)->exists()) {
                DB::table('ms_menu')->insert(['kode' => $kode, 'judul' => $judul, 'link' => $link, 'parent_id' => $target, 'kelompok' => $kelompok, 'urutan' => $urutan, 'aktif' => 1, 'sistem' => 0]);
            }
            $id = (int) DB::table('ms_menu')->where('kode', $kode)->value('id');
            foreach ($actions as $aksi) {
                DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
            }
        }
    }

    /** Tabel berisi riwayat posting tidak dihapus agar jejak nomor accounting tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (Schema::hasTable('tr_jurnal_postings') && DB::table('tr_jurnal_postings')->exists()) {
            throw new RuntimeException('Tabel tr_jurnal_postings sudah berisi data; hapus manual bila memang diperlukan.');
        }
        Schema::dropIfExists('tr_jurnal_postings');
        $ids = DB::table('ms_menu')->whereIn('kode', array_column(self::MENUS, 0))->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
