<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PR Departemen (specs/docs-to-be/fr-nfr-pr-departemen.md PRD-FR-01 – PRD-FR-18, USULAN menunggu BA; asal perilaku: RE modul non_rutin Sendigs).
 * Tabel: ms_departemen, pr_departemen_coa, pr_departemen, pr_departemen_detail, pr_departemen_lampiran.
 * Status PR tidak disimpan; diturunkan dari kolom approval/penolakan/penutupan (App\Support\PrDepartemen::status).
 * coa_master masih MyISAM dan ada di koneksi terpisah: id_coa tanpa FK fisik, divalidasi server.
 * Menu baru: pr_departemen, approval_pr_dept_finance, approval_pr_dept_management, master_data.departemen, pr_departemen_coa.
 * Hak menu TIDAK diberikan otomatis; administrator mengaturnya lewat Role & Permission.
 * metode_pembelian dan kasbon_created dicadangkan untuk modul hilir yang belum ada; modul ini tidak menulisnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('ms_departemen')) {
            Schema::create('ms_departemen', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('kode', 20)->unique();
                $t->string('nama', 100)->unique();
                $t->tinyInteger('aktif')->default(1);
                $this->audit($t);
            });
        }
        if (! Schema::hasTable('pr_departemen_coa')) {
            Schema::create('pr_departemen_coa', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->integer('id_coa')->unique();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
            });
        }
        if (! Schema::hasTable('pr_departemen')) {
            Schema::create('pr_departemen', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('no_pengajuan', 12)->unique();
                $t->string('no_pr', 12)->nullable()->unique();
                $t->unsignedInteger('id_departemen');
                $t->foreign('id_departemen')->references('id')->on('ms_departemen')->restrictOnDelete();
                $t->string('project_name', 100);
                $t->enum('tingkat_pr', ['normal', 'urgent'])->default('normal');
                $t->string('bank_name', 100)->nullable();
                $t->string('bank_account_no', 50)->nullable();
                $t->string('bank_account_name', 100)->nullable();
                $t->decimal('qty', 14, 2);
                $t->decimal('harga', 24, 2);
                $t->decimal('qty_rev', 14, 2)->nullable();
                $t->decimal('harga_rev', 24, 2)->nullable();
                $t->integer('app_finance_by')->nullable();
                $t->dateTime('app_finance_date')->nullable();
                $t->text('catatan_finance')->nullable();
                $t->integer('tolak_finance_by')->nullable();
                $t->dateTime('tolak_finance_date')->nullable();
                $t->text('alasan_tolak_finance')->nullable();
                $t->integer('app_management_by')->nullable();
                $t->dateTime('app_management_date')->nullable();
                $t->text('catatan_management')->nullable();
                $t->integer('tolak_management_by')->nullable();
                $t->dateTime('tolak_management_date')->nullable();
                $t->text('alasan_tolak_management')->nullable();
                $t->integer('closed_by')->nullable();
                $t->dateTime('closed_date')->nullable();
                $t->text('alasan_close')->nullable();
                $t->tinyInteger('metode_pembelian')->nullable();
                $this->audit($t);
                $t->index('created_by');
            });
        }
        if (! Schema::hasTable('pr_departemen_detail')) {
            Schema::create('pr_departemen_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_pr_departemen')->index();
                $t->foreign('id_pr_departemen')->references('id')->on('pr_departemen')->restrictOnDelete();
                $t->string('nm_barang', 255);
                $t->string('spec', 100)->nullable();
                $t->decimal('qty', 12, 2);
                $t->integer('id_satuan');
                $t->foreign('id_satuan')->references('id')->on('ms_satuan')->restrictOnDelete();
                $t->integer('id_coa');
                $t->decimal('harga', 18, 2);
                $t->decimal('qty_rev', 12, 2)->nullable();
                $t->decimal('harga_rev', 18, 2)->nullable();
                $t->date('tanggal');
                $t->text('keterangan')->nullable();
                $t->tinyInteger('kasbon_created')->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
            });
        }
        if (! Schema::hasTable('pr_departemen_lampiran')) {
            Schema::create('pr_departemen_lampiran', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_pr_departemen')->index();
                $t->foreign('id_pr_departemen')->references('id')->on('pr_departemen')->restrictOnDelete();
                $t->string('nama_file', 150);
                $t->string('file_path', 255);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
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
        $procurement = $this->parent('m_procurement', 'Procurement', function () {
            $after = (int) DB::table('ms_menu')->where('kode', 'm_pengajuan_biaya')->value('urutan');

            return $after > 0 ? $after + 3 : 83;
        });
        $approval = DB::table('ms_menu')->where('kode', 'm_approval')->value('id') ?? 0;
        $master = DB::table('ms_menu')->where('kode', 'm_master_data')->value('id') ?? 0;
        $pengaturan = DB::table('ms_menu')->where('kode', 'm_pengaturan')->value('id') ?? 0;
        foreach ([['pr_departemen', 'PR Departemen', '/pr-departemen', $procurement, 1, ['lihat', 'tambah', 'ubah', 'hapus']],
            ['approval_pr_dept_finance', 'Approval PR Dept Finance', '/pr-departemen/approval/finance', $approval, 1, ['lihat', 'approve']],
            ['approval_pr_dept_management', 'Approval PR Dept Management', '/pr-departemen/approval/management', $approval, 1, ['lihat', 'approve']],
            ['master_data.departemen', 'Departemen', '/master/departemen', $master, 2, ['lihat', 'tambah', 'ubah', 'aktif']],
            ['pr_departemen_coa', 'COA PR Departemen', '/pengaturan/coa-pr-departemen', $pengaturan, 1, ['lihat', 'ubah']]] as [$kode, $judul, $link, $parent, $kelompok, $actions]) {
            if (! DB::table('ms_menu')->where('kode', $kode)->exists()) {
                DB::table('ms_menu')->insert(['kode' => $kode, 'judul' => $judul, 'link' => $link, 'parent_id' => $parent, 'kelompok' => $kelompok,
                    'urutan' => (int) DB::table('ms_menu')->where('parent_id', $parent)->max('urutan') + 10, 'aktif' => 1, 'sistem' => 0]);
            }
            $id = (int) DB::table('ms_menu')->where('kode', $kode)->value('id');
            foreach ($actions as $action) {
                DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $action]);
            }
        }
    }

    private function parent(string $kode, string $judul, callable $order): int
    {
        if (! DB::table('ms_menu')->where('kode', $kode)->exists()) {
            DB::table('ms_menu')->insert(['kode' => $kode, 'judul' => $judul, 'link' => '#', 'parent_id' => 0, 'kelompok' => 1, 'urutan' => $order(), 'aktif' => 1, 'sistem' => 0]);
        }

        return (int) DB::table('ms_menu')->where('kode', $kode)->value('id');
    }

    /** Hanya struktur yang dihapus; tabel dengan data tidak dihapus agar riwayat tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (['pr_departemen', 'ms_departemen', 'pr_departemen_coa'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        foreach (['pr_departemen_lampiran', 'pr_departemen_detail', 'pr_departemen', 'pr_departemen_coa', 'ms_departemen'] as $table) {
            Schema::dropIfExists($table);
        }
        $ids = DB::table('ms_menu')->whereIn('kode', ['pr_departemen', 'approval_pr_dept_finance', 'approval_pr_dept_management', 'master_data.departemen', 'pr_departemen_coa'])->pluck('id');
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
        $procurement = DB::table('ms_menu')->where('kode', 'm_procurement')->value('id');
        if ($procurement && ! DB::table('ms_menu')->where('parent_id', $procurement)->exists()) {
            DB::table('ms_menu')->where('id', $procurement)->delete();
        }
    }
};
