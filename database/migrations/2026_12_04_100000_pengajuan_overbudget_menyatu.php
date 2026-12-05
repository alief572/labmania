<?php

use Brick\Math\BigDecimal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * [OBM] 01-12-2026, [PTB]/[ILU] 02-12-2026 (fr-nfr-pengajuan-biaya.md PB-FR-12/13, ERD "ERD Pengajuan Biaya"): overbudget menjadi bagian
 * pengajuan, bukan dokumen terpisah.
 *
 *  - pengajuan_biaya: nominal_overbudget, alasan_overbudget.
 *  - pengajuan_biaya_detail: nominal_overbudget; id_overbudget_detail dilepas (NULL pada id_penjualan_biaya = item di luar costing).
 *  - Data lama dipindahkan (lihat migrateData): overbudget yang benar-benar terpakai menjadi nominal_overbudget pada detail pengajuan.
 *
 * Tabel pengajuan_overbudget dan pengajuan_overbudget_detail TIDAK dihapus di sini: tetap sebagai arsip sampai hasil migrasi data diverifikasi,
 * lalu dihapus lewat migrasi tersendiri. Hanya kolom/FK yang mengarah ke tabel arsip itu yang dilepas agar tabel arsip dapat dihapus kelak.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (DB::connection()->getDriverName() === 'mysql' && ! in_array(DB::connection()->getDatabaseName(), ['labmania_laravel', 'labmania_laravel_test', 'db_labmania'], true)) {
            throw new RuntimeException('Migration pengajuan overbudget menyatu hanya untuk database Laravel terpisah.');
        }
        if (! Schema::hasTable('pengajuan_biaya')) {
            return;
        }
        Schema::table('pengajuan_biaya', function (Blueprint $t) {
            if (! Schema::hasColumn('pengajuan_biaya', 'nominal_overbudget')) {
                $t->decimal('nominal_overbudget', 15, 2)->default(0)->after('total');
            }
            if (! Schema::hasColumn('pengajuan_biaya', 'alasan_overbudget')) {
                $t->text('alasan_overbudget')->nullable()->after('nominal_overbudget');
            }
        });
        Schema::table('pengajuan_biaya_detail', function (Blueprint $t) {
            if (! Schema::hasColumn('pengajuan_biaya_detail', 'nominal_overbudget')) {
                $t->decimal('nominal_overbudget', 15, 2)->default(0)->after('total');
            }
        });
        if (Schema::hasColumn('pengajuan_biaya_detail', 'id_overbudget_detail')) {
            $this->migrateData();
            $this->dropLegacyLink();
        }
    }

    /**
     * Overbudget lama disetujui menambah budget item walau belum dipakai. Di model baru overbudget adalah kelebihan yang benar-benar diajukan,
     * jadi yang dipindahkan hanya bagian yang terpakai; Terpakai tidak berubah. Sisa overbudget lama yang belum terpakai dicatat di log aplikasi.
     */
    private function migrateData(): void
    {
        if (! Schema::hasTable('pengajuan_overbudget_detail')) {
            return;
        }
        // Item di luar costing: seluruh nilainya adalah overbudget.
        $outside = DB::table('pengajuan_biaya_detail')->whereNotNull('id_overbudget_detail')->update(['nominal_overbudget' => DB::raw('total')]);

        // Item costing: bagian pengajuan yang melewati estimasi item, paling banyak sebesar overbudget lama yang disetujui untuk item itu.
        $approved = DB::table('pengajuan_overbudget_detail as d')->join('pengajuan_overbudget as h', 'h.id', '=', 'd.id_overbudget')->where('h.status', 'disetujui')
            ->whereNotNull('d.id_penjualan_biaya')->selectRaw('d.id_penjualan_biaya, SUM(d.total) as total')->groupBy('d.id_penjualan_biaya')->pluck('total', 'id_penjualan_biaya');
        $unused = [];
        foreach ($approved as $costId => $cap) {
            $cost = DB::table('penjualan_program_biaya as b')->leftJoin('ms_satuan as s', 's.id', '=', 'b.id_satuan')->where('b.id', $costId)->first(['b.*', 's.nama as nama_satuan']);
            $program = $cost ? DB::table('penjualan_program')->where('id', $cost->id_penjualan)->first() : null;
            if (! $program) {
                continue;
            }
            $days = (int) (DB::table('penjualan_program_master')->where('id', $cost->id_penjualan_master)->value('durasi_hari') ?: $program->durasi_hari);
            $qty = match ($cost->nama_satuan) {
                'Day' => $days, 'Peserta/Event' => $program->target_peserta, 'Peserta/Day' => $program->target_peserta * $days, default => 1,
            };
            $estimasi = BigDecimal::of((string) $cost->harga)->multipliedBy($qty);
            $limit = $estimasi->plus((string) $cap);
            $running = BigDecimal::zero();
            $given = BigDecimal::zero();
            $details = DB::table('pengajuan_biaya_detail as d')->join('pengajuan_biaya as h', 'h.id', '=', 'd.id_pengajuan')->where('d.id_penjualan_biaya', $costId)
                ->whereIn('h.status', ['menunggu', 'disetujui', 'paid'])->orderBy('d.id')->get(['d.id', 'd.total']);
            foreach ($details as $d) {
                $before = $running;
                $running = $running->plus((string) $d->total);
                $top = $running->isGreaterThan($limit) ? $limit : $running;
                $bottom = $before->isGreaterThan($estimasi) ? $before : $estimasi;
                $portion = $top->isGreaterThan($bottom) ? $top->minus($bottom) : BigDecimal::zero();
                if ($portion->isGreaterThan(0)) {
                    DB::table('pengajuan_biaya_detail')->where('id', $d->id)->update(['nominal_overbudget' => (string) $portion->toScale(2)]);
                    $given = $given->plus($portion);
                }
            }
            $left = BigDecimal::of((string) $cap)->minus($given);
            if ($left->isGreaterThan(0)) {
                $unused[] = ['id_penjualan' => (int) $cost->id_penjualan, 'item' => $cost->item, 'overbudget_belum_terpakai' => (string) $left->toScale(2)];
            }
        }

        // Header: jumlah per detail + alasan dari dokumen overbudget lama bila ada.
        $reasons = DB::table('pengajuan_overbudget_detail as d')->join('pengajuan_overbudget as h', 'h.id', '=', 'd.id_overbudget')->where('h.status', 'disetujui')->get(['d.id', 'h.nomor', 'h.alasan'])->keyBy('id');
        $headers = DB::table('pengajuan_biaya_detail')->where('nominal_overbudget', '>', 0)->selectRaw('id_pengajuan, SUM(nominal_overbudget) as total')->groupBy('id_pengajuan')->pluck('total', 'id_pengajuan');
        foreach ($headers as $id => $total) {
            $source = DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $id)->whereNotNull('id_overbudget_detail')->pluck('id_overbudget_detail')->map(fn ($x) => $reasons->get($x))->filter()->first();
            $text = $source ? 'Migrasi dari '.$source->nomor.': '.$source->alasan : 'Migrasi dari Overbudget terpisah (disetujui sebelum overbudget menyatu dengan pengajuan).';
            DB::table('pengajuan_biaya')->where('id', $id)->update(['nominal_overbudget' => (string) BigDecimal::of((string) $total)->toScale(2), 'alasan_overbudget' => mb_substr($text, 0, 300)]);
        }
        Log::info('Migrasi overbudget menyatu: '.$outside.' detail di luar costing dan '.count($approved).' item costing diproses; overbudget lama belum terpakai tidak dipindahkan.', ['belum_terpakai' => $unused]);
    }

    private function dropLegacyLink(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $check = DB::selectOne("SELECT CONSTRAINT_NAME AS name FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='pengajuan_biaya_detail' AND CONSTRAINT_NAME='ck_pengajuan_sumber'");
            if ($check) {
                DB::statement('ALTER TABLE pengajuan_biaya_detail DROP CHECK ck_pengajuan_sumber');
            }
        }
        Schema::table('pengajuan_biaya_detail', function (Blueprint $t) {
            $t->dropForeign(['id_overbudget_detail']);
        });
        Schema::table('pengajuan_biaya_detail', function (Blueprint $t) {
            $t->dropColumn('id_overbudget_detail');
        });
    }

    /** Hanya struktur yang dikembalikan; nilai nominal_overbudget yang sudah dipindahkan tidak diubah kembali menjadi dokumen Overbudget. */
    public function down(): void
    {
        if (! Schema::hasTable('pengajuan_biaya')) {
            return;
        }
        if (! Schema::hasColumn('pengajuan_biaya_detail', 'id_overbudget_detail') && Schema::hasTable('pengajuan_overbudget_detail')) {
            Schema::table('pengajuan_biaya_detail', function (Blueprint $t) {
                $t->integer('id_overbudget_detail')->nullable();
                $t->foreign('id_overbudget_detail')->references('id')->on('pengajuan_overbudget_detail')->restrictOnDelete();
            });
        }
        Schema::table('pengajuan_biaya_detail', function (Blueprint $t) {
            if (Schema::hasColumn('pengajuan_biaya_detail', 'nominal_overbudget')) {
                $t->dropColumn('nominal_overbudget');
            }
        });
        Schema::table('pengajuan_biaya', function (Blueprint $t) {
            foreach (['nominal_overbudget', 'alasan_overbudget'] as $column) {
                if (Schema::hasColumn('pengajuan_biaya', $column)) {
                    $t->dropColumn($column);
                }
            }
        });
    }
};
