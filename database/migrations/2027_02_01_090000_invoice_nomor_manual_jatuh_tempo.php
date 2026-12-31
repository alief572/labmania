<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Review tim Labmania 31-12-2026 (IVC-FR-05, IVC-FR-21): nomor teks bebas 50 karakter, Tanggal Jatuh Tempo, Keterangan tambahan.
 * db_labmania hanya diizinkan dengan ALLOW_DB_LABMANIA_MIGRATION=1 pada proses ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->guard();
        Schema::table('invoice', fn (Blueprint $t) => $t->string('nomor', 50)->change());
        if (! Schema::hasColumn('invoice', 'tgl_jatuh_tempo')) {
            Schema::table('invoice', fn (Blueprint $t) => $t->date('tgl_jatuh_tempo')->nullable());
            // Invoice lama: Jatuh Tempo = Tanggal Invoice, sama dengan yang sudah tercetak.
            DB::table('invoice')->update(['tgl_jatuh_tempo' => DB::raw('tanggal')]);
            Schema::table('invoice', fn (Blueprint $t) => $t->date('tgl_jatuh_tempo')->nullable(false)->change());
        }
        if (! Schema::hasColumn('invoice', 'keterangan_tambahan')) {
            Schema::table('invoice', fn (Blueprint $t) => $t->string('keterangan_tambahan', 500)->nullable());
        }
    }

    public function down(): void
    {
        $this->guard();
        abort_if(DB::table('invoice')->whereRaw('LENGTH(nomor) > 30')->exists(), 500, 'Ada nomor Invoice lebih dari 30 karakter; kolom tidak dapat dikecilkan.');
        Schema::table('invoice', fn (Blueprint $t) => $t->dropColumn(['tgl_jatuh_tempo', 'keterangan_tambahan']));
        Schema::table('invoice', fn (Blueprint $t) => $t->string('nomor', 30)->change());
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }
};
