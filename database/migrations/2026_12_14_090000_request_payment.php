<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Request Payment (specs/docs-to-be/fr-nfr-request-payment.md RP-FR-01 – RP-FR-06, USULAN menunggu BA; asal perilaku: RE modul request_payment Sendigs).
 * Irisan pertama: sumber dokumen hanya Pengajuan Biaya (status disetujui). Tabel: rp_pengajuan, rp_pengajuan_detail, rp_reject_log, rp_pengajuan_lampiran.
 * Satu pengajuan biaya hanya boleh punya satu detail aktif: kolom kunci bernilai 1 selama menunggu atau disetujui, NULL bila ditolak;
 * unique (id_pengajuan_biaya, kunci) menegakkannya di database (NULL tidak bentrok).
 * Menu baru: header Pembayaran (m_pembayaran) dan request_payment. Menu approval dan record ditambahkan migrasi irisan berikutnya.
 * Hak menu TIDAK diberikan otomatis; administrator mengaturnya lewat Role & Permission.
 * pengajuan_biaya.id bertipe int bertanda, jadi kolom FK-nya int bertanda juga.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('rp_pengajuan')) {
            Schema::create('rp_pengajuan', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('nomor', 12)->unique();
                $t->enum('status', ['menunggu', 'selesai'])->default('menunggu')->index();
                $t->unsignedSmallInteger('jumlah_dokumen')->default(0);
                $t->decimal('total_dibayarkan', 20, 2)->default(0);
                $t->integer('submitted_by')->nullable();
                $t->dateTime('submitted_date')->nullable();
                $t->integer('decided_by')->nullable();
                $t->dateTime('decided_date')->nullable();
                $this->audit($t);
            });
        }
        if (! Schema::hasTable('rp_pengajuan_detail')) {
            Schema::create('rp_pengajuan_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_rp_pengajuan');
                $t->foreign('id_rp_pengajuan')->references('id')->on('rp_pengajuan')->restrictOnDelete();
                $t->integer('id_pengajuan_biaya');
                $t->foreign('id_pengajuan_biaya')->references('id')->on('pengajuan_biaya')->restrictOnDelete();
                $t->decimal('dpp', 20, 2);
                $t->tinyInteger('flag_ppn')->default(0);
                $t->tinyInteger('flag_pph21')->default(0);
                $t->tinyInteger('flag_pph23')->default(0);
                $t->decimal('nilai_ppn', 20, 2)->default(0);
                $t->decimal('nilai_pph', 20, 2)->default(0);
                $t->decimal('dibayarkan', 20, 2);
                $t->text('keterangan_finance')->nullable();
                $t->enum('keputusan', ['menunggu', 'disetujui', 'ditolak'])->default('menunggu');
                $t->text('alasan_tolak')->nullable();
                $t->tinyInteger('kunci')->nullable();
                $this->audit($t);
                $t->unique(['id_pengajuan_biaya', 'kunci'], 'uk_rp_detail_kunci');
            });
        }
        if (! Schema::hasTable('rp_reject_log')) {
            Schema::create('rp_reject_log', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->integer('id_pengajuan_biaya')->index();
                $t->foreign('id_pengajuan_biaya')->references('id')->on('pengajuan_biaya')->restrictOnDelete();
                $t->unsignedInteger('id_rp_pengajuan')->index();
                $t->foreign('id_rp_pengajuan')->references('id')->on('rp_pengajuan')->restrictOnDelete();
                $t->text('alasan');
                $t->integer('oleh')->nullable();
                $t->dateTime('tanggal');
            });
        }
        if (! Schema::hasTable('rp_pengajuan_lampiran')) {
            Schema::create('rp_pengajuan_lampiran', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_rp_pengajuan_detail')->index();
                $t->foreign('id_rp_pengajuan_detail')->references('id')->on('rp_pengajuan_detail')->restrictOnDelete();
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
        if (! DB::table('ms_menu')->where('kode', 'm_pembayaran')->exists()) {
            $after = (int) DB::table('ms_menu')->where('kode', 'm_procurement')->value('urutan');
            DB::table('ms_menu')->insert(['kode' => 'm_pembayaran', 'judul' => 'Pembayaran', 'link' => '#', 'parent_id' => 0, 'kelompok' => 1,
                'urutan' => $after > 0 ? $after + 3 : 86, 'aktif' => 1, 'sistem' => 0]);
        }
        $parent = (int) DB::table('ms_menu')->where('kode', 'm_pembayaran')->value('id');
        if (! DB::table('ms_menu')->where('kode', 'request_payment')->exists()) {
            DB::table('ms_menu')->insert(['kode' => 'request_payment', 'judul' => 'Request Payment', 'link' => '/request-payment', 'parent_id' => $parent, 'kelompok' => 1,
                'urutan' => (int) DB::table('ms_menu')->where('parent_id', $parent)->max('urutan') + 10, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', 'request_payment')->value('id');
        foreach (['lihat', 'tambah'] as $action) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $action]);
        }
    }

    /** Hanya struktur yang dihapus; tabel dengan data tidak dihapus agar riwayat pembayaran tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (['rp_pengajuan', 'rp_pengajuan_detail', 'rp_reject_log', 'rp_pengajuan_lampiran'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        foreach (['rp_pengajuan_lampiran', 'rp_reject_log', 'rp_pengajuan_detail', 'rp_pengajuan'] as $table) {
            Schema::dropIfExists($table);
        }
        $ids = DB::table('ms_menu')->where('kode', 'request_payment')->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
        $parent = DB::table('ms_menu')->where('kode', 'm_pembayaran')->value('id');
        if ($parent && ! DB::table('ms_menu')->where('parent_id', $parent)->exists()) {
            DB::table('ms_menu')->where('id', $parent)->delete();
        }
    }
};
