<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan Request Invoice (append-only, satu baris per versi), komentar, dan waktu terakhir dibaca per user (SO-FR-28, SO-FR-29, SO-NFR-08).
 * db_labmania hanya diizinkan dengan ALLOW_DB_LABMANIA_MIGRATION=1 pada proses ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->guard();
        $so = fn (Blueprint $t) => $t->foreign('id_sales_order')->references('id')->on('sales_order')->restrictOnDelete();
        if (! Schema::hasTable('sales_order_catatan')) {
            Schema::create('sales_order_catatan', function (Blueprint $t) use ($so) {
                $t->increments('id');
                $t->unsignedInteger('id_sales_order')->index();
                $t->text('catatan');
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $so($t);
            });
        }
        if (! Schema::hasTable('sales_order_komentar')) {
            Schema::create('sales_order_komentar', function (Blueprint $t) use ($so) {
                $t->increments('id');
                $t->unsignedInteger('id_sales_order')->index();
                $t->text('komentar');
                $t->string('file_lampiran', 255)->nullable();
                $t->string('nama_file', 255)->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $so($t);
            });
        }
        if (! Schema::hasTable('sales_order_baca')) {
            Schema::create('sales_order_baca', function (Blueprint $t) use ($so) {
                $t->increments('id');
                $t->unsignedInteger('id_sales_order');
                $t->integer('id_user');
                $t->dateTime('dibaca_date');
                $t->unique(['id_sales_order', 'id_user'], 'uk_sales_order_baca_user');
                $so($t);
            });
        }
    }

    public function down(): void
    {
        $this->guard();
        abort_if(DB::table('sales_order_catatan')->exists() || DB::table('sales_order_komentar')->exists(), 500, 'Masih ada catatan atau komentar Sales Order; tabel tidak dihapus.');
        foreach (['sales_order_baca', 'sales_order_komentar', 'sales_order_catatan'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }
};
