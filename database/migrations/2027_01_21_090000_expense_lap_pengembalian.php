<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Pengembalian lebih kasbon Expense Report Kasbon PR (ESP-FR-21 sampai ESP-FR-23). kembali_status NULL berarti Perlu Upload.
 * Bukti transfer memakai expense_lap_lampiran dengan jenis 'pengembalian' tanpa id_detail.
 */
return new class extends Migration
{
    private const COLUMNS = ['kembali_status', 'kembali_id_bank', 'kembali_coa_bank', 'kembali_bank', 'kembali_tanggal', 'kembali_nominal', 'kembali_upload_date', 'kembali_verifikasi_by', 'kembali_verifikasi_date', 'kembali_catatan'];

    public function up(): void
    {
        $this->guard();
        if (! Schema::hasTable('expense_lap')) {
            return;
        }
        if (! Schema::hasColumn('expense_lap', 'kembali_status')) {
            Schema::table('expense_lap', function (Blueprint $t) {
                $t->string('kembali_status', 25)->nullable()->index();
                $t->unsignedInteger('kembali_id_bank')->nullable();
                $t->string('kembali_coa_bank', 20)->nullable();
                $t->string('kembali_bank', 200)->nullable();
                $t->date('kembali_tanggal')->nullable();
                $t->decimal('kembali_nominal', 20, 2)->nullable();
                $t->dateTime('kembali_upload_date')->nullable();
                $t->integer('kembali_verifikasi_by')->nullable();
                $t->dateTime('kembali_verifikasi_date')->nullable();
                $t->text('kembali_catatan')->nullable();
            });
        }
        if (! Schema::hasColumn('expense_lap_lampiran', 'jenis')) {
            Schema::table('expense_lap_lampiran', fn (Blueprint $t) => $t->string('jenis', 20)->default('bukti'));
        }
    }

    /** Data pengembalian yang sudah ada tidak dihapus. */
    public function down(): void
    {
        $this->guard();
        if (! Schema::hasColumn('expense_lap', 'kembali_status')) {
            return;
        }
        if (DB::table('expense_lap')->whereNotNull('kembali_upload_date')->exists()) {
            throw new RuntimeException('Sudah ada data pengembalian kasbon; kolom tidak dihapus.');
        }
        Schema::table('expense_lap', fn (Blueprint $t) => $t->dropIndex(['kembali_status']));
        Schema::table('expense_lap', fn (Blueprint $t) => $t->dropColumn(self::COLUMNS));
        Schema::table('expense_lap_lampiran', fn (Blueprint $t) => $t->dropColumn('jenis'));
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }
};
