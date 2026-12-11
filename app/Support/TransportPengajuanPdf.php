<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Cetak "PENGAJUAN TRANSPORTASI" (RE expense transport_req_print): Informasi, Detail Transportasi per catatan, Informasi Bank, tanda tangan.
 * Beda dari Sendigs: nama dan tanggal penyetuju Finance sebenarnya; angka dari catatan terikat.
 */
class TransportPengajuanPdf
{
    private static function date(?string $value): string
    {
        return $value && $value !== '0000-00-00' ? Carbon::parse($value)->format('d F Y') : '-';
    }

    private static function num(mixed $v): string
    {
        return number_format((float) $v, 2, '.', ',');
    }

    /**
     * Bahan dokumen cetak dari hasil TransportPengajuan::find(); dipisah dari PDF agar dapat diuji tanpa mPDF.
     *
     * @param  array<string,mixed>  $p
     * @return array<string,mixed>
     */
    public static function data(array $p): array
    {
        $who = fn ($id) => $id ? (string) ($p['people'][$id] ?? '') : '';
        $rows = array_map(fn ($i) => ['tanggal' => self::date($i['tgl_doc']), 'no' => $i['no_doc'], 'nopol' => $i['nopol'], 'keperluan' => $i['keperluan'], 'rute' => $i['rute'],
            'bensin' => self::num($i['bensin']), 'tol' => self::num($i['tol']), 'parkir' => self::num($i['parkir']), 'lainnya' => self::num($i['lainnya']), 'km' => (string) $i['total_km'],
            'total' => self::num($i['total']), 'coa' => trim($i['coa'].' - '.$i['nm_coa'], ' -')], $p['inputs']);
        $sum = fn (string $k) => self::num(array_sum(array_map(fn ($i) => (float) $i[$k], $p['inputs'])));

        return [
            'judul' => 'PENGAJUAN TRANSPORTASI', 'nomor' => $p['no_doc'], 'pembuat' => (string) $p['nama'], 'tanggal' => self::date($p['tgl_doc']), 'periode' => self::date($p['date1']).' s/d '.self::date($p['date2']),
            'rows' => $rows, 'sum_bensin' => $sum('bensin'), 'sum_tol' => $sum('tol'), 'sum_parkir' => $sum('parkir'), 'sum_lainnya' => $sum('lainnya'),
            'sum_km' => (string) array_sum(array_map(fn ($i) => $i['total_km'], $p['inputs'])), 'total' => self::num($p['total']), 'bank' => $p['bank'], 'no_rekening' => $p['no_rekening'],
            'nama_rekening' => $p['nama_rekening'], 'status' => $p['phase_label'], 'tgl_buat' => self::date(substr((string) $p['created_date'], 0, 10)),
            'finance' => $who($p['app_finance_by']), 'tgl_finance' => $p['app_finance_by'] ? self::date(substr((string) $p['app_finance_date'], 0, 10)) : '',
            'perusahaan' => config('labmania.expense_coa.company'), 'printed' => (Auth::user()->nm_lengkap ?? '-').', '.now()->format('d-M-Y H:i:s').' / '.$p['no_doc'],
        ];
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
            $m = new Mpdf(['format' => 'A4', 'orientation' => 'L', 'tempDir' => $tmp, 'default_font' => 'dejavuserif', 'default_font_size' => 9,
                'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 16, 'margin_footer' => 6]);
            $m->SetTitle($data['judul'].' '.$data['nomor']);
            $m->SetAuthor('Labmania');
            $m->SetHTMLFooter('<div style="border-top:0.2mm solid #bbbbbb;padding-top:1.5mm;text-align:right;font-size:8pt;font-weight:bold;font-style:italic;">Printed by : '.e($data['printed']).'</div>');
            $m->WriteHTML(view('pdf.transport-pengajuan', $data)->render());

            return $m->Output('', Destination::STRING_RETURN);
        } finally {
            error_reporting($level);
        }
    }
}
