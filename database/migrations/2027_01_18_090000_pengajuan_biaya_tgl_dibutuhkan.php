<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Tanggal Dibutuhkan pada Pengajuan Biaya: batas maksimal dibayar (keputusan 21-12-2026). Nullable untuk pengajuan lama. */
return new class extends Migration
{
    public function up(): void
    {
        $this->guard();
        if (Schema::hasTable('pengajuan_biaya') && ! Schema::hasColumn('pengajuan_biaya', 'tgl_dibutuhkan')) {
            Schema::table('pengajuan_biaya', fn (Blueprint $t) => $t->date('tgl_dibutuhkan')->nullable()->after('tanggal'));
        }
    }

    public function down(): void
    {
        $this->guard();
        if (Schema::hasColumn('pengajuan_biaya', 'tgl_dibutuhkan')) {
            Schema::table('pengajuan_biaya', fn (Blueprint $t) => $t->dropColumn('tgl_dibutuhkan'));
        }
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }
};
