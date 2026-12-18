<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Cetak "PR ASSET" (RE pr_asset print_pr_asset): kop perusahaan, pita judul, No. PR dan PR Date, tabel barang, tiga kolom tanda tangan (Dibuat, Diperiksa, Diketahui Oleh).
 * Beda dari Sendigs: PDF lewat mPDF, kolom nilai dipisah Total dan per Unit (Sendigs memberi label "per unit" pada nilai yang berisi total), nama dan tanggal pembuat serta
 * penyetuju sebenarnya tercetak (Sendigs hanya garis titik-titik), semua angka dari snapshot PR.
 */
class PrAssetPdf
{
    private static function date(?string $value): string
    {
        return $value && $value !== '0000-00-00' ? Carbon::parse($value)->format('d F Y') : '-';
    }

    private static function money(float $v): string
    {
        return number_format($v, 2, '.', ',');
    }

    /** @return array<string, mixed> bahan dokumen cetak; dipisah dari PDF agar dapat diuji tanpa mPDF. */
    public static function data(object $h): array
    {
        $qty = (int) $h->qty;
        $total = (float) $h->nilai_pr;
        $people = DB::table('users')->whereIn('id_user', array_filter([$h->created_by, $h->app_by]))->pluck('nm_lengkap', 'id_user');

        return [
            'judul' => 'PR ASSET', 'nomor' => $h->no_pr, 'tanggal' => self::date($h->tgl_pr), 'perusahaan' => config('labmania.expense_coa.company'),
            'rows' => [[
                'nama' => mb_strtoupper((string) $h->nm_barang), 'qty' => $qty.' Pcs', 'total' => self::money($total), 'unit' => self::money($qty > 0 ? $total / $qty : 0),
                'dibutuhkan' => self::date($h->tgl_dibutuhkan), 'coa' => trim($h->no_coa.' - '.$h->nm_coa),
            ]],
            'departemen' => mb_strtoupper((string) $h->dept_name), 'status' => PrAsset::LABEL[PrAsset::status($h)],
            'pembuat' => (string) ($people[$h->created_by] ?? ''), 'tgl_buat' => self::date(substr((string) $h->created_date, 0, 10)),
            'penyetuju' => $h->app_by ? (string) ($people[$h->app_by] ?? '') : '', 'tgl_setuju' => $h->app_by ? self::date(substr((string) $h->app_date, 0, 10)) : '',
            'printed' => (Auth::user()->nm_lengkap ?? '-').', '.now()->format('d-M-Y H:i:s').' / '.$h->no_pr,
        ];
    }

    public static function make(object $h): string
    {
        $data = self::data($h);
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
            $m->WriteHTML(view('pdf.pr-asset', $data)->render());

            return $m->Output('', Destination::STRING_RETURN);
        } finally {
            error_reporting($level);
        }
    }
}
