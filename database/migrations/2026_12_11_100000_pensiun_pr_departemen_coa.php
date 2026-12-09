<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sumber COA item PR Departemen pindah ke Master COA Expense (coa_expense, baris jenis "PR Department").
 * Menu "COA PR Departemen" (pr_departemen_coa) beserta aksi dan haknya dihapus; tabel pr_departemen_coa di-drop hanya bila kosong.
 * pr_departemen_detail.id_coa tidak berubah (tetap id GL).
 */
return new class extends Migration
{
    private const MENU = 'pr_departemen_coa';

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (Schema::hasTable('pr_departemen_coa') && DB::table('pr_departemen_coa')->exists()) {
            throw new RuntimeException('pr_departemen_coa masih berisi data. Pindahkan dulu nomor COA-nya ke Master COA Expense jenis PR Department, lalu kosongkan tabel.');
        }
        $ids = DB::table('ms_menu')->where('kode', self::MENU)->pluck('id');
        foreach (['ms_group_akses', 'ms_user_akses', 'ms_menu_aksi'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->whereIn('id_menu', $ids)->delete();
            }
        }
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
        Schema::dropIfExists('pr_departemen_coa');
    }

    /** Membuat kembali tabel dan menu kosong; hak menu tidak dipulihkan. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('pr_departemen_coa')) {
            Schema::create('pr_departemen_coa', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->integer('id_coa')->unique();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
            });
        }
        $parent = DB::table('ms_menu')->where('kode', 'm_pengaturan')->value('id') ?? 0;
        if (! DB::table('ms_menu')->where('kode', self::MENU)->exists()) {
            DB::table('ms_menu')->insert(['kode' => self::MENU, 'judul' => 'COA PR Departemen', 'link' => '/pengaturan/coa-pr-departemen', 'parent_id' => $parent, 'kelompok' => 1,
                'urutan' => (int) DB::table('ms_menu')->where('parent_id', $parent)->max('urutan') + 10, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', self::MENU)->value('id');
        foreach (['lihat', 'ubah'] as $aksi) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
        }
    }
};
