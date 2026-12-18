<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Cetak "LAPORAN PENGELUARAN KAS KECIL" (RE expense_petty_cash pelaporan/print Sendigs): info pelaporan, kontrol saldo, daftar pencatatan beserta barisnya, tanda tangan.
 * Beda dari Sendigs: PDF dibuat server (Sendigs: HTML + window.print() dengan pdf.js/SweetAlert dari CDN); bukti dicantumkan sebagai daftar nama berkas, bukan disematkan.
 */
class PettyCashPdf
{
    private static function date(?string $value): string
    {
        return $value && $value !== '0000-00-00' ? Carbon::parse($value)->locale('id')->translatedFormat('d F Y') : '-';
    }

    private static function num(mixed $v): string
    {
        return number_format((float) $v, 0, ',', '.');
    }

    /**
     * Bahan dokumen cetak dari PelaporanPettyCash::find(); dipisah dari PDF agar dapat diuji tanpa mPDF.
     *
     * @param  array<string,mixed>  $p
     * @return array<string,mixed>
     */
    public static function data(array $p): array
    {
        $who = fn ($id) => $id ? (string) ($p['people'][$id] ?? '') : '';
        $items = array_map(fn ($c) => ['no' => $c['no_pencatatan'], 'tanggal' => self::date($c['tanggal']), 'request_by' => (string) $c['request_by'], 'keterangan' => (string) ($c['keterangan'] ?: '-'),
            'total' => self::num($c['grand_total']), 'lines' => array_map(fn ($l) => ['coa' => trim($l['coa_code'].' - '.$l['nm_coa'], ' -'), 'pengeluaran' => $l['pengeluaran'], 'spesifikasi' => (string) $l['spesifikasi'],
                'jumlah' => (string) $l['jumlah'], 'nominal' => self::num($l['nominal']), 'total' => self::num($l['total']), 'bukti' => implode(', ', array_column($l['bukti'], 'name'))], $c['lines'])], $p['pencatatan']);

        return ['judul' => 'LAPORAN PENGELUARAN KAS KECIL', 'nomor' => $p['no_pelaporan'], 'master' => $p['master'], 'periode' => self::date($p['periode_start']).' s/d '.self::date($p['periode_end']),
            'status' => $p['status_label'], 'pembuat' => (string) $p['nama'], 'tgl_buat' => self::date(substr((string) $p['created_date'], 0, 10)), 'items' => $items, 'grand_total' => self::num($p['grand_total']),
            'saldo_seharusnya' => $p['saldo_seharusnya'] === null ? '-' : self::num($p['saldo_seharusnya']), 'saldo_fisik' => $p['saldo_petty_cash'] === null ? '-' : self::num($p['saldo_petty_cash']),
            'selisih' => $p['selisih_saldo'] === null ? '-' : ((float) $p['selisih_saldo'] === 0.0 ? 'Sesuai' : ((float) $p['selisih_saldo'] > 0 ? '+' : '-').'Rp '.self::num(abs((float) $p['selisih_saldo']))), 'alasan_selisih' => (string) $p['alasan_selisih'], 'alasan_reject' => (string) $p['alasan_reject'],
            'approver' => $who($p['approved_by']), 'tgl_approve' => $p['approved_by'] ? self::date(substr((string) $p['approved_date'], 0, 10)) : '',
            'perusahaan' => config('labmania.expense_coa.company'), 'printed' => (Auth::user()->nm_lengkap ?? '-').', '.now()->format('d-M-Y H:i:s').' / '.$p['no_pelaporan']];
    }

    /** @param array<string,mixed> $p */
    public static function make(array $p): string
    {
        $data = self::data($p);
        $level = error_reporting();
        error_reporting($level & ~E_DEPRECATED); // mPDF di PHP 8.5 memunculkan deprecated yang merusak keluaran PDF
        try {
            $tmp = storage_path('app/mpdf');
            if (! is_dir($tmp)) {
                mkdir($tmp, 0775, true);
            }
            $m = new Mpdf(['format' => 'A4', 'orientation' => 'P', 'tempDir' => $tmp, 'default_font' => 'dejavuserif', 'default_font_size' => 9,
                'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 16, 'margin_footer' => 6]);
            $m->SetTitle($data['judul'].' '.$data['nomor']);
            $m->SetAuthor('Labmania');
            $m->SetHTMLFooter('<div style="border-top:0.2mm solid #bbbbbb;padding-top:1.5mm;text-align:right;font-size:8pt;font-weight:bold;font-style:italic;">Printed by : '.e($data['printed']).'</div>');
            $m->WriteHTML(view('pdf.petty-cash-pelaporan', $data)->render());

            return $m->Output('', Destination::STRING_RETURN);
        } finally {
            error_reporting($level);
        }
    }
}
