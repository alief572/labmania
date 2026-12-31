<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Invoice
{
    /** Pilihan di Master Company / Peserta. Non PKP tetap dipakai (keputusan 31-12-2026, menggantikan [KPN-1]). */
    public const PERLAKUAN = ['PKP', 'WAPU', 'KB', 'NONPKP'];

    public static function uninvoiced()
    {
        return DB::table('sales_order as s')->where('s.status', 'siap')
            // Program / quotation gratis tidak pernah ditagih (IVC-FR-19).
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('quotation as gq')->join('penjualan_program as gp', 'gp.id', '=', 'gq.id_penjualan')->whereColumn('gq.id', 's.id_quotation')
                ->where(fn ($w) => $w->where('gq.is_gratis', 1)->orWhere('gp.is_gratis', 1)))
            ->where(fn ($w) => $w->whereNotExists(fn ($q) => $q->selectRaw('1')->from('invoice as i')->whereColumn('i.id_sales_order', 's.id')->where('i.status', 'invoiced'))
                // TOP (SO-FR-24): SO tetap di Uninvoiced sampai semua termin punya invoice aktif.
                ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('quotation as tq')->whereColumn('tq.id', 's.id_quotation')->where('tq.cara_bayar', 'top')
                    ->whereRaw('(SELECT COUNT(*) FROM invoice ti WHERE ti.id_sales_order = s.id AND ti.status = ?) < (SELECT COUNT(*) FROM quotation_termin tt WHERE tt.id_quotation = tq.id)', ['invoiced'])))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('quotation_peserta as x')->whereColumn('x.id_quotation', 's.id_quotation')->where('x.status', 'deal'));
    }

    public static function rupiah(string|int $value): string
    {
        $rounded = (string) BigDecimal::of((string) $value)->toScale(0, RoundingMode::HalfUp);

        return 'Rp '.preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $rounded);
    }

    public static function terbilang(string|int $value): string
    {
        $n = (int) $value;
        $words = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
        if ($n < 12) {
            return $words[$n];
        }
        if ($n < 20) {
            return $words[$n - 10].' belas';
        }
        if ($n < 100) {
            return trim($words[intdiv($n, 10)].' puluh '.self::terbilang($n % 10));
        }
        if ($n < 200) {
            return trim('seratus '.self::terbilang($n - 100));
        }
        if ($n < 1000) {
            return trim($words[intdiv($n, 100)].' ratus '.self::terbilang($n % 100));
        }
        if ($n < 2000) {
            return trim('seribu '.self::terbilang($n - 1000));
        }
        foreach ([1000000000000000 => 'kuadriliun', 1000000000000 => 'triliun', 1000000000 => 'miliar', 1000000 => 'juta', 1000 => 'ribu'] as $unit => $word) {
            if ($n >= $unit) {
                return trim(self::terbilang(intdiv($n, $unit)).' '.$word.' '.self::terbilang($n % $unit));
            }
        }

        return '';
    }

    /**
     * Keadaan termin TOP sebuah SO: daftar termin, invoice aktif per termin, dan termin berikutnya yang belum ditagih.
     * Null bila quotation Full payment.
     */
    public static function terminState(object $quotation, int $soId, bool $lock = false): ?array
    {
        $termin = Quotation::termin($quotation);
        if (! $termin) {
            return null;
        }
        $billed = DB::table('invoice')->where('id_sales_order', $soId)->where('status', 'invoiced')->whereNotNull('termin_ke')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('termin_ke');
        $next = null;
        foreach ($termin as $t) {
            if (! $billed->has($t->urutan)) {
                $next = (int) $t->urutan;
                break;
            }
        }

        return ['termin' => $termin, 'billed' => $billed, 'next' => $next, 'total' => count($termin), 'so' => $soId];
    }

    /** True bila semua tagihan SO sudah terbit: satu invoice aktif (Full) atau satu per termin (TOP). */
    public static function complete(object $quotation, int $soId): bool
    {
        $state = self::terminState($quotation, $soId);

        return $state ? $state['next'] === null : DB::table('invoice')->where('id_sales_order', $soId)->where('status', 'invoiced')->exists();
    }

    public static function row(int $id, bool $lock = false): object
    {
        return DB::table('invoice')->where('id', $id)->when($lock, fn ($q) => $q->lockForUpdate())->first() ?? abort(404);
    }

    public static function account(string $key, ?int $selected = null): object
    {
        $config = config('labmania.invoice.coa.'.$key, []);
        $id = $selected ?: ($config['id'] ?? null);
        $number = $config['number'] ?? null;
        $query = Coa::query();
        $rows = $id ? $query->where('id', $id)->get() : ($number ? $query->where('no_perkiraan', $number)->get() : collect());
        if ($rows->count() !== 1 || trim((string) $rows->first()?->no_perkiraan) === '' || trim((string) $rows->first()?->nama) === '') {
            throw ValidationException::withMessages(['coa_penjualan' => 'Konfigurasi COA '.$key.' belum valid atau ambigu; pilih ID akun GL level 5 yang sah.']);
        }

        return $rows->first();
    }

    /** Data pajak Company yang masih kosong sebelum Invoice boleh dibuat (IVC-FR-04, [KRL-11]). */
    public static function pajakKurang(?object $company): array
    {
        return array_keys(array_filter(['NPWP' => trim((string) $company?->npwp) === '', 'Perlakuan PPN' => ! in_array($company?->perlakuan_ppn, self::PERLAKUAN, true)]));
    }

    /**
     * Data tagihan sebelum SO Siap invoice dan Add Invoicing (SO-FR-07, IVC-FR-04 [KPN-1]).
     * Company: Alamat, ber-PPN tambah NPWP dan Perlakuan PPN. Personal mengikuti peserta pemesan (peserta Deal pertama):
     * Alamat, ber-PPN tambah NPWP atau NIK. Perlakuan PPN dari Master Peserta (bawaan PKP); peserta di bawah Company mengikuti company.
     */
    public static function dataTagihan(object $q, ?object $company, Collection $people): array
    {
        $ppn = (bool) $q->is_ppn;
        $kurang = [];
        $person = $people->first();
        $master = ! $q->id_customer && ($person->id_peserta ?? null) ? DB::table('ms_peserta')->where('id', $person->id_peserta)->whereNull('deleted_date')->first() : null;
        // Peserta di bawah company: Data Pembeli mengikuti Master Company (IVC-FR-20).
        $induk = ($master->id_customer ?? null) ? DB::table('master_customer')->where('id_customer', $master->id_customer)->whereNull('deleted_date')->first() : null;
        if ($q->id_customer) {
            $target = ['master' => 'Master Company', 'nama' => $company?->name_customer ?? $q->id_customer, 'url' => '/master/company?q='.$q->id_customer];
            if (trim((string) $company?->address_office) === '') {
                $kurang[] = 'Alamat';
            }
            if ($ppn && ! self::npwpSah($company?->npwp)) {
                $kurang[] = 'NPWP';
            }
        } else {
            $target = ['master' => 'Master Peserta', 'nama' => $master->nama ?? $person->nama ?? '-', 'url' => '/master/peserta'.($master ? '?q='.$master->kode : '')];
            if (trim((string) $q->alamat) === '' && trim((string) ($master->alamat ?? '')) === '' && trim((string) $induk?->address_office) === '') {
                $kurang[] = 'Alamat';
            }
            if ($ppn && ! self::npwpSah($induk?->npwp) && ! self::npwpSah($master->npwp_instansi ?? null) && trim((string) ($master->nik ?? $person->nik ?? '')) === '') {
                $kurang[] = 'NPWP atau NIK';
            }
        }

        $perlakuan = $q->id_customer ? $company?->perlakuan_ppn : self::perlakuan($induk, $master);
        if ($ppn && ! in_array($perlakuan, self::PERLAKUAN, true)) {
            $kurang[] = 'Perlakuan PPN';
            if ($induk) {
                $target = ['master' => 'Master Company', 'nama' => $induk->name_customer, 'url' => '/master/company?q='.$induk->id_customer];
            }
            $perlakuan = '';
        }

        // Data Pembeli sesuai NPWP (IVC-FR-20): Company dari vat_name / npwp_address / npwp; Personal dari Master Peserta, NIK bila tanpa NPWP.
        $co = $q->id_customer ? $company : $induk;
        $npwp = $co ? $co->npwp : ($master->npwp_instansi ?? null);
        $pakaiNpwp = $co || self::npwpSah($npwp);
        $pembeli = [
            'nama' => trim((string) ($co ? $co->vat_name : ($master->nama ?? $person->nama ?? ''))),
            'alamat' => trim((string) ($co ? $co->npwp_address : (($master->alamat ?? null) ?: $q->alamat))),
            'jenis' => $pakaiNpwp ? 'NPWP' : 'NIK',
            'nomor' => (string) ($pakaiNpwp ? $npwp : ($master->nik ?? $person->nik ?? '')),
            'id_customer' => $co?->id_customer, 'id_peserta' => $co ? null : ($master->id ?? null),
            'sumber' => $co ? 'Master Company '.$co->name_customer : 'Master Peserta',
        ];

        return ['perlakuan' => $perlakuan, 'kurang' => $kurang, 'pembeli' => $pembeli] + $target;
    }

    /** Peserta di bawah company mengikuti company; peserta personal bawaan PKP. */
    private static function perlakuan(?object $company, ?object $master): ?string
    {
        return $company ? $company->perlakuan_ppn : (($master->ppn_perlakuan ?? null) ?: 'PKP');
    }

    /** Persen PPN quotation: 0 untuk customer Non PKP, agar nilainya sama dengan Invoice. Personal memakai peserta pemesan. */
    public static function ppnPersen(?string $idCustomer, ?object $person): int
    {
        $company = fn (?string $id) => $id ? DB::table('master_customer')->where('id_customer', $id)->whereNull('deleted_date')->first(['perlakuan_ppn']) : null;
        $master = ! $idCustomer && ($person->id_peserta ?? null) ? DB::table('ms_peserta')->where('id', $person->id_peserta)->whereNull('deleted_date')->first(['id_customer', 'ppn_perlakuan']) : null;

        return self::perlakuan($company($idCustomer ?: ($master->id_customer ?? null)), $master) === 'NONPKP' ? 0 : 11;
    }

    private static function npwpSah(?string $npwp): bool
    {
        return (bool) preg_match('/^(\d{15}|\d{16})$/', preg_replace('/[.\-\s]/', '', (string) $npwp));
    }

    /** Isian Data Pembeli dari form, divalidasi dan dinormalkan; sumber dan jenis identitas tetap dari server. */
    private static function pembeli(array $asal, array $in): array
    {
        // Nama Personal = nama peserta; hanya diubah di Master Peserta.
        $baru = ['nama' => $asal['id_customer'] ? trim((string) ($in['nama'] ?? '')) : $asal['nama'], 'alamat' => trim((string) ($in['alamat'] ?? '')),
            'jenis' => $asal['jenis'], 'nomor' => preg_replace('/[.\-\s]/', '', (string) ($in['nomor'] ?? ''))];
        $galat = array_filter([
            'pembeli.nama' => $baru['nama'] === '' ? 'Nama sesuai NPWP wajib diisi.' : null,
            'pembeli.alamat' => $baru['alamat'] === '' ? 'Alamat sesuai NPWP wajib diisi.' : null,
            'pembeli.nomor' => $asal['jenis'] === 'NIK' ? (preg_match('/^\d{16}$/', $baru['nomor']) ? null : 'NIK harus 16 digit.') : (self::npwpSah($baru['nomor']) ? null : 'NPWP harus 15 atau 16 digit.'),
        ]);
        if ($galat) {
            throw ValidationException::withMessages($galat);
        }

        return $baru;
    }

    /** Data Pembeli yang diubah di Add Invoicing ikut memperbarui master dalam transaksi Save yang sama (IVC-FR-20). */
    private static function simpanPembeli(array $asal, array $baru): void
    {
        [$table, $key, $id, $modul, $audit, $kolom] = $asal['id_customer']
            ? ['master_customer', 'id_customer', $asal['id_customer'], 'Master Company', ['modified_by' => Auth::id(), 'modified_on' => now()], ['nama' => 'vat_name', 'alamat' => 'npwp_address', 'nomor' => 'npwp']]
            : ['ms_peserta', 'id', $asal['id_peserta'], 'Master Peserta', ['updated_by' => Auth::id(), 'updated_date' => now()], ['alamat' => 'alamat', 'nomor' => $asal['jenis'] === 'NIK' ? 'nik' : 'npwp_instansi']];
        $old = $id ? DB::table($table)->where($key, $id)->lockForUpdate()->first() : null;
        if (! $old) {
            return;
        }
        $rapi = fn (string $f, $v) => $f === 'nomor' ? preg_replace('/[.\-\s]/', '', (string) $v) : trim((string) $v);
        $ubah = [];
        foreach ($kolom as $f => $c) {
            if ($rapi($f, $old->$c) !== $baru[$f]) {
                $ubah[$c] = $baru[$f];
            }
        }
        if ($ubah) {
            DB::table($table)->where($key, $id)->update($ubah + $audit);
            $ref = $asal['id_customer'] ?: $old->kode;
            write_log($modul, 'Edit', 'Data pembeli '.$ref.' diperbarui dari Add Invoicing', ['old' => (array) $old, 'new' => array_merge((array) $old, $ubah, $audit)], $table, $asal['id_customer'] ? null : $id, $ref);
        }
    }

    public static function pesanTagihan(array $tagihan): string
    {
        return 'Data tagihan belum lengkap: '.implode(', ', $tagihan['kurang']).'. Lengkapi di '.$tagihan['master'].' ('.$tagihan['nama'].').';
    }

    /** Dipanggil hanya saat membuat Invoice baru; Invoice yang sudah ada tetap dapat dibuka. */
    public static function requireTagihan(array $source): void
    {
        if ($source['tagihan']['kurang']) {
            throw ValidationException::withMessages(['invoice' => self::pesanTagihan($source['tagihan'])]);
        }
    }

    public static function source(int $soId): array
    {
        $so = SalesOrder::row($soId);
        $detail = SalesOrder::detail($so);
        $q = $detail['quotation'];
        if ($detail['gratis']) {
            throw ValidationException::withMessages(['invoice' => 'Program atau quotation gratis tidak dibuatkan invoice.']);
        }
        if ($so->status !== 'siap' || $q->status !== 'deal' || $detail['peserta']->isEmpty()) {
            throw ValidationException::withMessages(['invoice' => 'Invoice memerlukan SO Siap invoice dengan peserta Deal.']);
        }
        if ($detail['closed']) {
            throw ValidationException::withMessages(['invoice' => 'Program sudah Closed; perubahan ditolak.']);
        }
        if (Reconfirmation::pending($q)) {
            throw ValidationException::withMessages(['invoice' => 'Selesaikan seluruh konfirmasi ulang peserta Deal sebelum membuat Invoice baru.']);
        }
        if ($detail['program']['jenis'] === 'b2b' && ($q->skema_harga !== 'allin' || $q->tujuan !== 'company')) {
            throw ValidationException::withMessages(['invoice' => 'B2B wajib All-in 1 company; rekonsiliasi quotation diperlukan.']);
        }
        $count = $detail['peserta']->count();
        $state = self::terminState($q, $soId);
        $detail['perlakuan_ppn'] = $q->is_ppn ? $detail['tagihan']['perlakuan'] : 'PKP';
        // Kosong hanya bila master belum lengkap; pemanggil menolaknya lewat requireTagihan().
        $treatment = $detail['perlakuan_ppn'] ?: 'PKP';
        $detail['termin'] = null;
        if ($state && $state['next'] !== null) {
            $ke = $state['next'];
            $detail['termin'] = ['ke' => $ke, 'dari' => $state['total'], 'persen' => (string) $state['termin'][$ke - 1]->persen, 'keterangan' => $state['termin'][$ke - 1]->keterangan];
            $detail['amounts'] = self::terminAmounts($q, $count, $treatment, $state, $ke);
        } else {
            $detail['amounts'] = self::calculate($q, $count, $treatment);
        }

        return $detail;
    }

    public static function journals(array $rows, array $accounts, string $number, string $quotation, string $date, string $treatment): array
    {
        self::balance($rows);

        return array_map(function ($r, $i) use ($accounts, $number, $quotation, $date, $treatment) {
            $a = $accounts[$r[0]];

            return ['urutan' => $i + 1, 'tanggal' => $date, 'company' => 'PT LabMania Indonesia Jaya', 'coa' => $a->id,
                'no_coa' => $a->no_perkiraan, 'nama_coa' => $a->nama, 'deskripsi' => $a->nama.' - '.$number.' - '.$quotation.(['KB' => ' - Kawasan Berikat', 'NONPKP' => ' - Non PKP'][$treatment] ?? ''), 'debit' => $r[1], 'credit' => $r[2]];
        }, $rows, array_keys($rows));
    }

    public static function accounts(array $rows, int $revenue): array
    {
        $accounts = ['penjualan' => self::account('penjualan', $revenue)];
        foreach ($rows as $r) {
            $accounts[$r[0]] = self::account($r[0], $r[0] === 'penjualan' ? $revenue : null);
        }

        return $accounts;
    }

    public static function save(int $soId, array $input): int
    {
        return Sales::transaction(function () use ($soId, $input) {
            $read = SalesOrder::row($soId);
            Sales::open(Sales::program($read->id_penjualan, true));
            $so = SalesOrder::row($soId, true);
            Quotation::row($so->id_quotation, true);
            $state = self::terminState(Quotation::row($so->id_quotation, true), $soId, true);
            $ke = null;
            if ($state) {
                // Form membawa termin yang ditagih agar klik ganda tidak menagih termin berikutnya.
                $ke = (int) ($input['termin_ke'] ?? 0);
                if ($ke < 1 || $ke > $state['total']) {
                    throw ValidationException::withMessages(['termin_ke' => 'Pilih termin yang ditagih.']);
                }
                if (! $state['billed']->has($ke) && $state['next'] !== $ke) {
                    throw ValidationException::withMessages(['termin_ke' => 'Termin '.$ke.' belum waktunya ditagih atau data berubah; muat ulang.']);
                }
            }
            $existing = DB::table('invoice')->where('id_sales_order', $soId)->where('status', 'invoiced')
                ->when($state, fn ($w) => $w->where('termin_ke', $ke))->first();
            if ($existing) {
                $faktur = trim($input['no_faktur'] ?? '');
                if ($existing->tanggal !== $input['tanggal'] || $existing->tgl_jatuh_tempo !== $input['tgl_jatuh_tempo'] || ($existing->no_faktur ?? '') !== $faktur || $existing->nomor !== trim($input['nomor']) || (int) $existing->coa_penjualan !== (int) $input['coa_penjualan']) {
                    throw ValidationException::withMessages(['invoice' => 'SO sudah memiliki Invoice aktif dengan data berbeda.']);
                }

                return $existing->id;
            }
            $source = self::source($soId);
            self::requireTagihan($source);
            $q = $source['quotation'];
            $faktur = $q->is_ppn ? trim($input['no_faktur'] ?? '') : '';
            self::requireFakturUnik($faktur);
            $rows = self::journal($source['amounts'], $source['perlakuan_ppn']);
            $accounts = self::accounts($rows, $input['coa_penjualan']);
            // Nomor teks bebas dari Finance (IVC-FR-05); unik tanpa membedakan huruf besar/kecil.
            $number = trim($input['nomor']);
            if (DB::table('invoice')->whereRaw('LOWER(nomor) = ?', [mb_strtolower($number)])->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['nomor' => 'Nomor Invoice '.$number.' sudah dipakai invoice lain.']);
            }
            // Snapshot hanya fakta cetak; token, path berkas dan konfigurasi privat tidak disalin.
            $snapshot = array_intersect_key($source, array_flip(['so', 'program', 'judul', 'produk', 'sales', 'company', 'perlakuan_ppn']));
            // Termin yang benar-benar ditagih ($ke), bukan "termin berikutnya" dari source(), agar snapshot historis tetap tepat.
            $snapshot['termin'] = $state ? ['ke' => $ke, 'dari' => $state['total'], 'persen' => (string) $state['termin'][$ke - 1]->persen, 'keterangan' => $state['termin'][$ke - 1]->keterangan] : null;
            $snapshot['quotation'] = array_intersect_key((array) $q, array_flip(['id', 'nomor', 'revisi', 'tujuan', 'kepada_nama', 'up_nama', 'alamat', 'skema_harga', 'harga_peserta', 'harga_allin', 'paket_maks_peserta', 'tambahan_per_peserta', 'diskon', 'is_ppn']));
            $snapshot['quotation']['nomor'] = Sales::display($q);
            $snapshot['peserta'] = $source['peserta']->map(fn ($p) => array_intersect_key((array) $p, array_flip(['id', 'nama', 'instansi', 'jabatan'])))->all();
            if ($q->tujuan === 'personal') {
                $snapshot['quotation']['kepada_nama'] = $source['peserta']->first()->nama;
                $snapshot['quotation']['up_nama'] = $source['peserta']->first()->nama;
            }
            $asal = $source['tagihan']['pembeli'];
            $snapshot['pembeli'] = array_intersect_key($asal, array_flip(['nama', 'alamat', 'jenis', 'nomor']));
            if ($q->is_ppn) {
                $snapshot['pembeli'] = self::pembeli($asal, $input['pembeli'] ?? []);
                self::simpanPembeli($asal, $snapshot['pembeli']);
            }
            $header = ['nomor' => $number, 'tanggal' => $input['tanggal'], 'tgl_jatuh_tempo' => $input['tgl_jatuh_tempo'], 'keterangan_tambahan' => trim($input['keterangan_tambahan'] ?? '') ?: null, 'id_sales_order' => $soId, 'id_quotation' => $q->id, 'id_penjualan' => $so->id_penjualan,
                'cara_tagih' => 'satu', 'termin_ke' => $ke, 'perlakuan_ppn' => $source['perlakuan_ppn'], 'no_faktur' => $faktur !== '' ? $faktur : null,
                ...$source['amounts'], 'coa_penjualan' => $input['coa_penjualan'], 'status' => 'invoiced', 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), ...self::audit()];
            $id = DB::table('invoice')->insertGetId($header);
            $count = count($snapshot['peserta']);
            $part = BigDecimal::of($header['penjualan'])->dividedBy($count, 0, RoundingMode::Down);
            foreach ($snapshot['peserta'] as $i => $p) {
                $nominal = $i === $count - 1 ? BigDecimal::of($header['penjualan'])->minus($part->multipliedBy($count - 1)) : $part;
                DB::table('invoice_peserta')->insert(['id_invoice' => $id, 'id_quotation_peserta' => $p['id'], 'nama' => $p['nama'], 'nominal' => (string) $nominal, ...self::audit()]);
            }
            $journals = self::journals($rows, $accounts, $number, $q->nomor, $input['tanggal'], $header['perlakuan_ppn']);
            foreach ($journals as $j) {
                DB::table('invoice_jurnal')->insert(['id_invoice' => $id, 'jenis' => 'invoice', ...$j, ...self::audit()]);
            }
            write_log('Invoice', 'Tambah', 'Tambah '.$number.' dari '.$so->nomor, ['new' => $header, 'detail_changes' => ['Jurnal' => ['old' => [], 'new' => $journals]]], 'invoice', $id, $number);

            return $id;
        });
    }

    private static function requireFakturUnik(string $faktur, ?int $kecuali = null): void
    {
        if ($faktur !== '' && DB::table('invoice')->where('no_faktur', $faktur)->where('status', 'invoiced')->when($kecuali, fn ($q) => $q->where('id', '!=', $kecuali))->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['no_faktur' => 'Nomor Faktur sudah dipakai invoice lain.']);
        }
    }

    /** Ubah Keterangan tambahan setelah Invoice dibuat (IVC-FR-21); tidak menyentuh nilai atau jurnal. */
    public static function keterangan(int $id, ?string $teks): void
    {
        Sales::transaction(function () use ($id, $teks) {
            Sales::open(Sales::program(self::row($id)->id_penjualan, true));
            $old = self::row($id, true);
            if ($old->status !== 'invoiced') {
                throw ValidationException::withMessages(['keterangan_tambahan' => 'Invoice Batal tidak dapat diubah.']);
            }
            $baru = trim((string) $teks) ?: null;
            if ($baru === $old->keterangan_tambahan) {
                return;
            }
            $new = ['keterangan_tambahan' => $baru, 'updated_by' => Auth::id(), 'updated_date' => now()];
            DB::table('invoice')->where('id', $id)->update($new);
            write_log('Invoice', 'Edit', 'Keterangan tambahan '.$old->nomor, ['old' => (array) $old, 'new' => array_merge((array) $old, $new)], 'invoice', $id, $old->nomor);
        });
    }

    /** Pembuat Invoice = penanda tangan Invoice dan Kuitansi (IVC-FR-22). @return array{nama: string, ttd: ?string} */
    public static function pembuat(object $invoice): array
    {
        $u = DB::table('users as u')->leftJoin('ms_user_karyawan as k', 'k.id_user', '=', 'u.id_user')->where('u.id_user', $invoice->created_by)->first(['u.nm_lengkap', 'k.nama', 'k.ttd_file']);

        return ['nama' => $u?->nama ?: ($u?->nm_lengkap ?: (string) config('labmania.invoice.print.penanda_tangan')), 'ttd' => QuotationPdf::signature($u?->ttd_file)];
    }

    /** Isi / Ubah Nomor Faktur setelah faktur terbit (IVC-FR-17). */
    public static function faktur(int $id, array $input): void
    {
        Sales::transaction(function () use ($id, $input) {
            $read = self::row($id);
            Sales::open(Sales::program($read->id_penjualan, true));
            $old = self::row($id, true);
            if ($old->status !== 'invoiced' || empty(json_decode($old->snapshot, true)['quotation']['is_ppn'])) {
                throw ValidationException::withMessages(['no_faktur' => 'Nomor Faktur hanya untuk Invoice aktif ber-PPN.']);
            }
            $faktur = trim($input['no_faktur']);
            self::requireFakturUnik($faktur, $id);
            $new = ['no_faktur' => $faktur, 'tgl_faktur' => ($input['tgl_faktur'] ?? null) ?: $old->tanggal];
            if ($old->no_faktur === $new['no_faktur'] && ($old->tgl_faktur ?? null) === $new['tgl_faktur']) {
                return;
            }
            DB::table('invoice')->where('id', $id)->update($new);
            $before = ['no_faktur' => $old->no_faktur, 'tgl_faktur' => $old->tgl_faktur ?? null];
            write_log('Invoice', 'Edit', 'Nomor Faktur '.$old->nomor, ['old' => $before, 'new' => $new], 'invoice', $id, $old->nomor);
        });
    }

    public const AWALAN_KUITANSI = 'LM-I/AM/PAL/';

    /** Nomor kuitansi seri sendiri, diberikan saat cetak pertama; cetak ulang memakai nomor yang sama (IVC-FR-18). */
    public static function kuitansi(int $id): object
    {
        return Sales::transaction(function () use ($id) {
            $invoice = self::row($id, true);
            if ($invoice->status !== 'invoiced') {
                throw ValidationException::withMessages(['pdf' => 'Kuitansi hanya untuk Invoice aktif.']);
            }
            if (! $invoice->no_kuitansi) {
                $prefix = self::AWALAN_KUITANSI.Carbon::parse($invoice->tanggal_bayar ?: $invoice->tanggal)->format('m/y');
                $invoice->no_kuitansi = CodeGenerator::next('invoice', $prefix, 'no_kuitansi');
                DB::table('invoice')->where('id', $id)->update(['no_kuitansi' => $invoice->no_kuitansi]);
            }

            return $invoice;
        });
    }

    public static function audit(): array
    {
        return ['created_by' => Auth::id(), 'created_date' => now()];
    }

    public static function record(int $id, array $input, bool $withholding = false): void
    {
        Sales::transaction(function () use ($id, $input, $withholding) {
            $read = self::row($id);
            Sales::open(Sales::program($read->id_penjualan, true));
            $old = self::row($id, true);
            if ($old->status !== 'invoiced') {
                throw ValidationException::withMessages(['invoice' => 'Invoice tidak aktif.']);
            }
            $changes = [];
            if ($withholding) {
                if ($old->perlakuan_ppn !== 'WAPU' || BigDecimal::of((string) $old->ppn)->isZero()) {
                    throw ValidationException::withMessages(['invoice' => 'Bukti setor hanya untuk Invoice WAPU dengan PPN.']);
                }
                $existing = DB::table('invoice_bukti_setor')->where('id_invoice', $id)->first();
                if ($existing) {
                    self::same($existing->tanggal === $input['tanggal'] && ($existing->nomor ?? '') === ($input['nomor'] ?? ''));

                    return;
                }
                // Gunakan COA jurnal Invoice historis, bukan pemetaan yang mungkin berubah.
                $original = DB::table('invoice_jurnal')->where('id_invoice', $id)->where('jenis', 'invoice')->get();
                $advance = $original->first(fn ($j) => (int) $j->coa !== (int) $old->coa_penjualan && BigDecimal::of((string) $j->debit)->isEqualTo((string) $old->ppn) && $j->urutan === 3);
                $liability = $original->firstWhere('urutan', 4);
                if (! $advance || ! $liability || trim((string) $advance->no_coa) === '' || trim((string) $advance->nama_coa) === ''
                    || trim((string) $liability->no_coa) === '' || trim((string) $liability->nama_coa) === '') {
                    throw ValidationException::withMessages(['invoice' => 'Jurnal WAPU historis memerlukan rekonsiliasi.']);
                }
                $snapshot = json_decode($old->snapshot, true, 512, JSON_THROW_ON_ERROR);
                $rows = [['hutang_wapu', (string) $old->ppn, '0'], ['uang_muka_wapu', '0', (string) $old->ppn]];
                $journals = self::journals($rows, ['hutang_wapu' => (object) ['id' => $liability->coa, 'no_perkiraan' => $liability->no_coa, 'nama' => $liability->nama_coa], 'uang_muka_wapu' => (object) ['id' => $advance->coa, 'no_perkiraan' => $advance->no_coa, 'nama' => $advance->nama_coa]], $old->nomor, $snapshot['quotation']['nomor'], $input['tanggal'], 'WAPU');
                foreach ($journals as $j) {
                    DB::table('invoice_jurnal')->insert(['id_invoice' => $id, 'jenis' => 'bukti_setor', ...$j, ...self::audit()]);
                }
                DB::table('invoice_bukti_setor')->insert(['id_invoice' => $id, 'tanggal' => $input['tanggal'], 'nomor' => $input['nomor'] ?? null, ...self::audit()]);
                $changes = ['Jurnal bukti setor' => ['old' => [], 'new' => $journals], 'Bukti setor' => ['old' => null, 'new' => $input]];
                $update = [];
            } else {
                PenerimaanPiutang::assertNoReceipt($id, 'Catat Lunas manual');
                if ($old->tanggal_bayar !== null) {
                    self::same($old->tanggal_bayar === $input['tanggal'] && ($old->keterangan_bayar ?? '') === ($input['keterangan'] ?? ''));

                    return;
                }
                $update = ['tanggal_bayar' => $input['tanggal'], 'keterangan_bayar' => $input['keterangan'] ?? null, 'bayar_by' => Auth::id(), 'bayar_date' => now()];
            }
            $update += ['updated_by' => Auth::id(), 'updated_date' => now()];
            DB::table('invoice')->where('id', $id)->update($update);
            write_log('Invoice', $withholding ? 'Bukti Setor WAPU' : 'Catat Lunas', ($withholding ? 'Bukti setor ' : 'Lunas ').$old->nomor,
                ['old' => (array) $old, 'new' => array_merge((array) $old, $update), 'detail_changes' => $changes], 'invoice', $id, $old->nomor);
        });
    }

    private static function same(bool $same): void
    {
        if (! $same) {
            throw ValidationException::withMessages(['invoice' => 'Pencatatan sudah tersimpan dengan data berbeda dan tidak dapat diubah.']);
        }
    }

    /**
     * Nilai invoice termin ke-$ke: penjualan dan biaya lain = persen x nilai Deal, termin terakhir menampung selisih
     * terhadap invoice aktif lain. DPP, PPN, dan total diturunkan per invoice dengan rumus yang sama seperti Full payment.
     */
    public static function terminAmounts(object $quotation, int $count, string $treatment, array $state, int $ke): array
    {
        $full = self::calculate($quotation, $count, $treatment);
        $billed = DB::table('invoice')->where('id_sales_order', $state['so'])->where('status', 'invoiced')->where('termin_ke', '!=', $ke)->get(['id', 'biaya_lain']);
        // Penjualan yang sudah ditagih dihitung dari bagian peserta yang masih Deal: peserta yang keluar (refund) tidak lagi dihitung, sehingga
        // termin terakhir menagih sisa nilai Deal yang benar. Tanpa peserta keluar hasilnya sama dengan jumlah penjualan invoice lain.
        $sold = BigDecimal::zero();
        $nominals = DB::table('invoice_peserta as ip')->join('quotation_peserta as x', 'x.id', '=', 'ip.id_quotation_peserta')
            ->whereIn('ip.id_invoice', $billed->pluck('id')->all())->where('x.status', 'deal')->pluck('ip.nominal');
        foreach ($nominals as $nominal) {
            $sold = $sold->plus((string) $nominal);
        }
        $other = $billed->reduce(fn ($carry, $i) => $carry->plus((string) $i->biaya_lain), BigDecimal::zero());
        $part = ['penjualan' => Quotation::terminShare($state['termin'], $ke, $full['penjualan'], (string) $sold),
            'biaya_lain' => Quotation::terminShare($state['termin'], $ke, $full['biaya_lain'], (string) $other)];

        return self::calculate($quotation, $count, $treatment, $part);
    }

    public static function calculate(object $quotation, int $count, string $treatment, ?array $part = null): array
    {
        $q = Quotation::calculate($quotation, $count);
        $sale = BigDecimal::of($part['penjualan'] ?? $q['dpp'])->toScale(0, RoundingMode::HalfUp);
        $other = BigDecimal::of($part['biaya_lain'] ?? $q['biaya_lain'])->toScale(0, RoundingMode::HalfUp);
        $dpp = $quotation->is_ppn ? $sale->multipliedBy(11)->dividedBy(12, 0, RoundingMode::HalfUp) : BigDecimal::zero();
        // Non PKP: DPP tetap dihitung, PPN tidak dipungut (mengikuti Invoicing Sendigs).
        $tax = $treatment === 'NONPKP' ? BigDecimal::zero() : $dpp->multipliedBy(12)->dividedBy(100, 0, RoundingMode::HalfUp);
        $total = $sale->plus($tax)->plus($other);
        if ($sale->isNegative() || $other->isNegative() || $total->isGreaterThan('999999999999999999')) {
            throw ValidationException::withMessages(['invoice' => 'Nilai Invoice di luar batas yang didukung.']);
        }

        return array_map('strval', ['penjualan' => $sale, 'dpp' => $dpp, 'ppn' => $tax, 'biaya_lain' => $other,
            'total_tagihan' => $total, 'piutang' => $treatment === 'PKP' ? $total : $sale->plus($other)]);
    }

    public static function journal(array $h, string $treatment): array
    {
        $revenue = (string) BigDecimal::of($h['penjualan'])->plus($h['biaya_lain']);
        $rows = [['piutang', $h['piutang'], '0'], ['penjualan', '0', $revenue]];
        if ($treatment === 'PKP') {
            $rows[] = ['ppn_dn', '0', $h['ppn']];
        } elseif ($treatment === 'WAPU') {
            $rows[] = ['uang_muka_wapu', $h['ppn'], '0'];
            $rows[] = ['hutang_wapu', '0', $h['ppn']];
        }
        $rows = array_values(array_filter($rows, fn ($r) => $r[1] !== '0' || $r[2] !== '0'));
        self::balance($rows);

        return $rows;
    }

    public static function balance(array $rows): void
    {
        $balance = BigDecimal::zero();
        foreach ($rows as $r) {
            $balance = $balance->plus($r[1])->minus($r[2]);
        }
        if (! $balance->isZero()) {
            throw ValidationException::withMessages(['jurnal' => 'Jurnal Invoice tidak seimbang.']);
        }
    }
}
