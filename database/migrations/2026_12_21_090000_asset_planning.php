<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Asset Planning: Rencana Pembelian Asset, Approval Finance (level 1), dan Approval Management (level 2)
 * (asset_planning, asset_planning_log), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul asset_planning Sendigs (satu controller, satu tabel, tiga menu). Nama tabel dan kolom inti mengikuti produksi Sendigs
 * (code_plan, no_pr, nm_coa, budget, qty, tahun, bulan) agar modul hilir (PR Asset) dan migrasi data nanti tetap cocok.
 * Beda dari produksi: departemen = ms_departemen (FK fisik, bukan HRIS), pelaku = id_user, budget decimal(20,2), status disimpan eksplisit di kolom phase
 * (menunggu_finance, menunggu_management, disetujui, ditolak_finance, ditolak_management) menggantikan pasangan status + sts_finance, approver tercatat
 * (app_finance_by/date, app_mgmt_by/date, tolak_*), riwayat tiap keputusan di asset_planning_log, code_plan UNIK.
 * Tidak dibawa: rev_*, budget_pr, budget_po, terpakai, sisa, coa_akum, close_pr, id_costcenter (tidak ada input atau pemakai di Sendigs).
 * Menu: asset_planning, approval_asset_planning_finance, approval_asset_planning_management (semua sub-menu Budget, kelompok 5). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const MENUS = [
        ['asset_planning', 'Asset Planning', '/asset-planning', 40, ['lihat', 'tambah', 'ubah', 'hapus']],
        ['approval_asset_planning_finance', 'Approval Asset Planning Finance', '/approval/asset-planning/finance', 50, ['lihat', 'approve']],
        ['approval_asset_planning_management', 'Approval Asset Planning Management', '/approval/asset-planning/management', 60, ['lihat', 'approve']],
    ];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('asset_planning')) {
            Schema::create('asset_planning', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('code_plan', 12)->unique();
                $t->string('no_pr', 20)->nullable();
                $t->unsignedInteger('id_dept');
                $t->string('nama_asset', 200);
                $t->unsignedSmallInteger('tahun');
                $t->unsignedTinyInteger('bulan');
                $t->string('coa', 45);
                $t->string('nm_coa', 255);
                $t->decimal('budget', 20, 2);
                $t->unsignedInteger('qty');
                $t->string('keterangan', 255)->nullable();
                $t->string('phase', 25)->default('menunggu_finance');
                $t->integer('app_finance_by')->nullable();
                $t->dateTime('app_finance_date')->nullable();
                $t->integer('app_mgmt_by')->nullable();
                $t->dateTime('app_mgmt_date')->nullable();
                $t->integer('tolak_by')->nullable();
                $t->dateTime('tolak_date')->nullable();
                $t->text('tolak_alasan')->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->char('deleted', 1)->default('N');
                $t->integer('deleted_by')->nullable();
                $t->dateTime('deleted_date')->nullable();
                $t->index(['phase', 'deleted']);
                $t->index(['id_dept', 'tahun']);
                $t->index('no_pr');
                $t->foreign('id_dept')->references('id')->on('ms_departemen')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('asset_planning_log')) {
            Schema::create('asset_planning_log', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('asset_planning_id');
                $t->string('aksi', 25);
                $t->integer('actor')->nullable();
                $t->dateTime('date');
                $t->text('note')->nullable();
                $t->index('asset_planning_id');
                $t->foreign('asset_planning_id')->references('id')->on('asset_planning')->restrictOnDelete();
            });
        }
        $this->menus();
    }

    private function menus(): void
    {
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
        foreach (self::MENUS as [$kode, $judul, $link, $urutan, $actions]) {
            if (! DB::table('ms_menu')->where('kode', $kode)->exists()) {
                DB::table('ms_menu')->insert(['kode' => $kode, 'judul' => $judul, 'link' => $link, 'parent_id' => $target, 'kelompok' => 5,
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
        $tables = ['asset_planning_log', 'asset_planning'];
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
