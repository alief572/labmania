<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * [UJK-1] 01-12-2026 (FR-22): kombinasi 4 atribut boleh sama bila Judul berbeda. Unique index Product aktif
 * kini (kombinasi_aktif, judul). Aturan lebih longgar, jadi data lama selalu lolos; tidak ada perubahan data.
 * db_labmania hanya diizinkan dengan ALLOW_DB_LABMANIA_MIGRATION=1 pada proses ini.
 */
return new class extends Migration
{
    private const OLD = 'uk_paket_kombinasi_aktif';

    private const NEW = 'uk_paket_judul_kombinasi_aktif';

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');

        if (! Schema::hasColumn('paket_produk', 'kombinasi_aktif') || $this->hasIndex(self::NEW)) {
            return;
        }
        // Tambah dulu baru hapus yang lama, agar tidak ada jeda tanpa jaring pengaman.
        DB::statement('ALTER TABLE paket_produk ADD UNIQUE KEY '.self::NEW.' (kombinasi_aktif, judul)');
        if ($this->hasIndex(self::OLD)) {
            DB::statement('ALTER TABLE paket_produk DROP INDEX '.self::OLD);
        }
    }

    public function down(): void
    {
        if (! $this->hasIndex(self::NEW)) {
            return;
        }
        $dups = DB::table('paket_produk')->whereNotNull('kombinasi_aktif')->groupBy('kombinasi_aktif')->havingRaw('COUNT(*) > 1')->count();
        abort_if($dups > 0, 500, "Ada $dups kombinasi Product aktif ganda (judul berbeda). Nonaktifkan salah satunya dulu.");
        if (! $this->hasIndex(self::OLD)) {
            DB::statement('ALTER TABLE paket_produk ADD UNIQUE KEY '.self::OLD.' (kombinasi_aktif)');
        }
        DB::statement('ALTER TABLE paket_produk DROP INDEX '.self::NEW);
    }

    private function hasIndex(string $name): bool
    {
        return collect(Schema::getIndexes('paket_produk'))->contains(fn ($i) => $i['name'] === $name);
    }
};
