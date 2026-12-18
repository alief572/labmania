<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Budget Pembayaran Periodik (master per departemen), pengajuan perubahan BG, Approval Perubahan Budget, dan anggaran hasil Proses Budget
 * (ms_budget_rutin, tr_budget_bg, tr_budget_bg_line, ms_budget), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul budget_periodik dan approval_perubahan_budget Sendigs (specs_non_operation_cloning/docs/modules/budget_periodik, BR-BP-01..10, BR-APB-01..08).
 * Nama tabel dan kolom inti mengikuti produksi Sendigs agar modul hilir (pengajuan_rutin, pembayaran_rutin, jurnal) dan migrasi data nanti tetap cocok.
 * Beda dari produksi: departemen = ms_departemen (FK fisik, bukan HRIS), pelaku = id_user, nilai decimal(20,2), ms_budget dibuat minimal (tahun, coa, kategori,
 * bulan_1..12, total) dengan satu baris per (tahun, coa, kategori) supaya Proses Budget dapat upsert (F-BP-06). ms_periodik_counter dan ms_budget_rutin_alokasi tidak dibawa.
 * Menu: budget_periodik (sub-menu Budget, kelompok 5) dan approval_perubahan_budget (sub-menu Approval Non Operation, kelompok 3). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('ms_budget_rutin')) {
            Schema::create('ms_budget_rutin', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedInteger('departement');
                $t->string('coa', 50);
                $t->string('nama', 500);
                $t->string('tipe', 45)->default('bulan');
                $t->string('tanggal', 10);
                $t->decimal('nilai', 20, 2)->default(0);
                $t->string('keterangan', 500)->nullable();
                $t->string('kode_id', 100)->nullable();
                $t->unsignedInteger('masa_berlaku')->default(0);
                $t->unsignedInteger('masa_awal')->default(0);
                $t->tinyInteger('aktif')->default(1);
                $t->tinyInteger('boleh_ulang_periode')->default(0);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->index(['departement', 'aktif']);
                $t->foreign('departement')->references('id')->on('ms_departemen')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('tr_budget_bg')) {
            Schema::create('tr_budget_bg', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('no_bg', 20)->unique();
                $t->unsignedInteger('departement');
                $t->string('status', 10)->default('pending');
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->dateTime('decided_date')->nullable();
                $t->index(['departement', 'status']);
                $t->foreign('departement')->references('id')->on('ms_departemen')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('tr_budget_bg_line')) {
            Schema::create('tr_budget_bg_line', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('no_bg', 20);
                $t->string('kind', 5);
                $t->unsignedBigInteger('id_budget')->nullable();
                $t->text('before_json')->nullable();
                $t->text('after_json');
                $t->string('fields', 255)->nullable();
                $t->string('decision', 1)->nullable();
                $t->text('note')->nullable();
                $t->integer('decided_by')->nullable();
                $t->dateTime('decided_date')->nullable();
                $t->index('no_bg');
                $t->index('id_budget');
                $t->foreign('no_bg')->references('no_bg')->on('tr_budget_bg')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('ms_budget')) {
            Schema::create('ms_budget', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedSmallInteger('tahun');
                $t->string('coa', 45);
                $t->string('kategori', 100);
                for ($i = 1; $i <= 12; $i++) {
                    $t->decimal("bulan_{$i}", 20, 2)->default(0);
                }
                $t->decimal('total', 20, 2)->default(0);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unique(['tahun', 'coa', 'kategori']);
            });
        }
        $this->menus();
    }

    private function menus(): void
    {
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
        foreach ([['budget_periodik', 'Budget Periodik', '/budget-periodik', 5, 30, ['lihat', 'tambah', 'ubah']],
            ['approval_perubahan_budget', 'Approval Perubahan Budget', '/approval/perubahan-budget', 3, 35, ['lihat', 'approve']]] as [$kode, $judul, $link, $kelompok, $urutan, $actions]) {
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
        $tables = ['tr_budget_bg_line', 'tr_budget_bg', 'ms_budget_rutin', 'ms_budget'];
        foreach ($tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
        $ids = DB::table('ms_menu')->whereIn('kode', ['budget_periodik', 'approval_perubahan_budget'])->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
