<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Lokasi, waktu, dan target peserta per Master Program (PJ-FR-39, PJ-FR-40, [LTP]).
 * Kolom per Master Program boleh kosong: kosong berarti ikut header, sehingga data lama tidak berubah arti.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->guard();
        if (! Schema::hasTable('penjualan_program_master') || Schema::hasColumn('penjualan_program_master', 'target_peserta')) {
            return;
        }
        Schema::table('penjualan_program', function (Blueprint $t) {
            $t->boolean('lokasi_sama')->default(true);
        });
        // Lokasi/waktu program menjadi gabungan beberapa Master Program ("A / B"), jadi kolom header dilebarkan.
        if (DB::connection()->getDriverName() === 'mysql') {
            Schema::table('penjualan_program', function (Blueprint $t) {
                $t->string('lokasi', 500)->nullable()->change();
                $t->string('waktu', 255)->nullable()->change();
            });
        }
        Schema::table('penjualan_program_master', function (Blueprint $t) {
            $t->string('lokasi', 150)->nullable();
            $t->string('waktu', 50)->nullable();
            $t->unsignedInteger('target_peserta')->nullable();
        });
        DB::statement('UPDATE penjualan_program_master SET
            target_peserta = (SELECT p.target_peserta FROM penjualan_program p WHERE p.id = penjualan_program_master.id_penjualan),
            lokasi = (SELECT SUBSTR(p.lokasi, 1, 150) FROM penjualan_program p WHERE p.id = penjualan_program_master.id_penjualan),
            waktu = (SELECT SUBSTR(p.waktu, 1, 50) FROM penjualan_program p WHERE p.id = penjualan_program_master.id_penjualan)');
    }

    public function down(): void
    {
        $this->guard();
        if (! Schema::hasColumn('penjualan_program_master', 'target_peserta')) {
            return;
        }
        Schema::table('penjualan_program_master', fn (Blueprint $t) => $t->dropColumn(['lokasi', 'waktu', 'target_peserta']));
        Schema::table('penjualan_program', fn (Blueprint $t) => $t->dropColumn('lokasi_sama'));
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }
};
