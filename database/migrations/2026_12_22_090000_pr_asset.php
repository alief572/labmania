<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PR Asset dan Approval PR Asset Management (pr_asset_header, pr_asset_detail), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul pr_asset Sendigs (tran_pr_header + tran_pr_detail dengan category 'asset'; satu PR = satu rencana asset = satu barang).
 * Nama kolom inti mengikuti Sendigs (no_pr PRAyyNNNN, id_barang = code_plan, nm_barang, qty, nilai_pr, tgl_dibutuhkan, metode_pembelian) agar PO/Kasbon/Direct Payment
 * dan migrasi data nanti cocok. Beda dari produksi: tabel khusus asset dengan FK fisik ke asset_planning dan ms_departemen, pelaku = id_user, satu tingkat approval
 * (Management), status diturunkan dari kolom (closed, tolak, app) bukan app_status_1..3, keputusan dan pembatalan tercatat (tolak_*, closed_*), nilai_pr = total budget rencana.
 * Tidak dibawa: app_status_1/2 (Head, Cost Control nonaktif di produksi), kasbon_created, checklist, in_gudang, tb_pr_stage_log (progress dihitung dari kolom).
 * Menu: pr_asset (sub-menu Purchase Request, kelompok 2) dan approval_pr_asset_management (sub-menu Approval Non Operation, kelompok 3). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const MENUS = [
        ['pr_asset', 'PR Asset', '/pr-asset', 2, 30, ['lihat', 'tambah', 'hapus']],
        ['approval_pr_asset_management', 'Approval PR Asset Management', '/pr-asset/approval', 3, 70, ['lihat', 'approve']],
    ];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('pr_asset_header')) {
            Schema::create('pr_asset_header', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('no_pr', 12)->unique();
                $t->unsignedBigInteger('id_asset_planning');
                $t->string('code_plan', 12);
                $t->unsignedInteger('id_dept');
                $t->date('tgl_pr');
                $t->string('dokumen_path', 255);
                $t->string('dokumen_nama', 150);
                $t->string('metode_pembelian', 5)->nullable();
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
                $t->index('id_asset_planning');
                $t->index('created_by');
                $t->foreign('id_asset_planning')->references('id')->on('asset_planning')->restrictOnDelete();
                $t->foreign('id_dept')->references('id')->on('ms_departemen')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('pr_asset_detail')) {
            Schema::create('pr_asset_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_pr_asset');
                $t->string('id_barang', 20);
                $t->string('nm_barang', 200);
                $t->string('no_coa', 45);
                $t->string('nm_coa', 255);
                $t->unsignedInteger('qty');
                $t->decimal('nilai_pr', 20, 2);
                $t->date('tgl_dibutuhkan');
                $t->index('id_pr_asset');
                $t->foreign('id_pr_asset')->references('id')->on('pr_asset_header')->restrictOnDelete();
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
        $tables = ['pr_asset_detail', 'pr_asset_header'];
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
