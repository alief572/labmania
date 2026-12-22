<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Request Over Budget kembali menjadi dokumen terpisah dari pengajuan (keputusan user 21-12-2026, menggantikan [OBM] 01-12-2026).
 * Tabel arsip pengajuan_overbudget* sengaja tidak dipakai ulang: isinya sudah dipindahkan ke pengajuan_biaya_detail.nominal_overbudget,
 * sehingga memakainya lagi membuat budget terhitung dua kali. Hak menu TIDAK diberikan otomatis; diatur lewat Role & Permission.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->guard();
        if (! Schema::hasTable('pengajuan_biaya')) {
            return;
        }
        if (! Schema::hasTable('pengajuan_ob')) {
            Schema::create('pengajuan_ob', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->integer('id', true);
                $t->string('nomor', 30)->unique();
                $t->integer('id_penjualan')->index();
                $t->foreign('id_penjualan')->references('id')->on('penjualan_program')->restrictOnDelete();
                $t->enum('tipe_biaya', ['fixed', 'variable']);
                $t->date('tanggal');
                $t->decimal('total', 15, 2);
                $t->enum('status', ['menunggu', 'disetujui', 'ditolak', 'batal'])->default('menunggu');
                $t->integer('request_by')->index();
                foreach (['approved', 'closed'] as $c) {
                    $t->integer($c.'_by')->nullable();
                    $t->dateTime($c.'_date')->nullable();
                }
                $t->text('alasan_tolak')->nullable();
                $this->audit($t);
            });
        }
        if (! Schema::hasTable('pengajuan_ob_detail')) {
            Schema::create('pengajuan_ob_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->integer('id', true);
                $t->integer('id_ob');
                $t->foreign('id_ob')->references('id')->on('pengajuan_ob')->restrictOnDelete();
                // NULL = item baru di luar costing.
                $t->integer('id_penjualan_biaya')->nullable();
                $t->foreign('id_penjualan_biaya')->references('id')->on('penjualan_program_biaya')->restrictOnDelete();
                $t->string('item', 150);
                $t->decimal('qty', 10, 2);
                $t->decimal('harga', 15, 2);
                $t->decimal('total', 15, 2);
                $t->string('alasan', 300);
                $this->audit($t);
            });
        }
        if (! Schema::hasColumn('pengajuan_biaya_detail', 'id_ob_detail')) {
            Schema::table('pengajuan_biaya_detail', function (Blueprint $t) {
                $t->integer('id_ob_detail')->nullable();
                $t->foreign('id_ob_detail')->references('id')->on('pengajuan_ob_detail')->restrictOnDelete();
            });
        }
        DB::transaction(function () {
            $approval = DB::table('ms_menu')->where('kode', 'm_approval')->value('id');
            if (! DB::table('ms_menu')->where('kode', 'approval_overbudget')->exists()) {
                DB::table('ms_menu')->insert(['kode' => 'approval_overbudget', 'judul' => 'Approval Over Budget', 'link' => '/approval/overbudget',
                    'parent_id' => $approval ?? 0, 'kelompok' => 1, 'urutan' => 15, 'aktif' => 1, 'sistem' => 0]);
            }
            $id = (int) DB::table('ms_menu')->where('kode', 'approval_overbudget')->value('id');
            foreach (['lihat', 'approve'] as $aksi) {
                DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
            }
        });
    }

    public function down(): void
    {
        $this->guard();
        if (Schema::hasColumn('pengajuan_biaya_detail', 'id_ob_detail')) {
            Schema::table('pengajuan_biaya_detail', function (Blueprint $t) {
                $t->dropForeign(['id_ob_detail']);
            });
            Schema::table('pengajuan_biaya_detail', function (Blueprint $t) {
                $t->dropColumn('id_ob_detail');
            });
        }
        Schema::dropIfExists('pengajuan_ob_detail');
        Schema::dropIfExists('pengajuan_ob');
        $id = DB::table('ms_menu')->where('kode', 'approval_overbudget')->value('id');
        if ($id) {
            foreach (['ms_group_akses', 'ms_user_akses', 'ms_menu_aksi'] as $table) {
                DB::table($table)->where('id_menu', $id)->delete();
            }
            DB::table('ms_menu')->where('id', $id)->delete();
        }
    }

    private function audit(Blueprint $t): void
    {
        $t->integer('created_by')->nullable();
        $t->dateTime('created_date')->nullable();
        $t->integer('updated_by')->nullable();
        $t->dateTime('updated_date')->nullable();
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }
};
