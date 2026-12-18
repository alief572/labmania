<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Cetak "PENGAJUAN KASBON" (RE expense kasbon_pr_dept_print / kasbon_pr_stok_print / kasbon_pr_asset_print): Informasi Pengajuan, Detail Pengajuan, Informasi Bank, tanda tangan.
 * Satu template untuk ketiga jenis PR. Beda dari Sendigs: nama dan tanggal penyetuju Finance dan Management sebenarnya (Sendigs menulis nama tetap), angka dari snapshot kasbon.
 */
class KasbonPrPdf
{
    private static function date(?string $value): string
    {
        return $value && $value !== '0000-00-00' ? Carbon::parse($value)->format('d F Y') : '-';
    }

    private static function num(mixed $v, int $dec = 2): string
    {
        return number_format((float) $v, $dec, '.', ',');
    }

    /**
     * Bahan dokumen cetak dari hasil KasbonPr::find(); dipisah dari PDF agar dapat diuji tanpa mPDF.
     *
     * @param  array<string,mixed>  $k
     * @return array<string,mixed>
     */
    public static function data(array $k): array
    {
        $who = fn ($id) => $id ? (string) ($k['people'][$id] ?? '') : '';
        $rows = array_map(fn ($l) => ['nama' => mb_strtoupper((string) $l['nm_barang']), 'spec' => (string) $l['spec'], 'qty' => self::num($l['qty']), 'unit' => (string) $l['unit'],
            'harga' => self::num($l['harga']), 'total' => self::num($l['total'])], $k['lines']);

        return [
            'judul' => 'PENGAJUAN KASBON', 'nomor' => $k['no_doc'], 'no_pr' => $k['no_pr'], 'jenis' => $k['jenis_label'], 'departemen' => mb_strtoupper((string) $k['dept_name']),
            'pembuat' => (string) $k['nama'], 'tanggal' => self::date($k['tgl_doc']), 'keperluan' => $k['keperluan'], 'keterangan' => $k['keterangan'], 'coa' => trim($k['coa'].' - '.$k['nm_coa'], ' -'),
            'rows' => $rows, 'ada_spec' => collect($rows)->contains(fn ($r) => $r['spec'] !== ''), 'nominal' => self::num($k['nominal']), 'nilai_pr' => self::num($k['nilai_pr']),
            'alasan_lebih' => (string) $k['alasan_lebih'], 'bank' => $k['bank'], 'no_rekening' => $k['no_rekening'], 'nama_rekening' => $k['nama_rekening'], 'status' => $k['phase_label'],
            'tgl_buat' => self::date(substr((string) $k['created_date'], 0, 10)),
            'finance' => $who($k['app_finance_by']), 'tgl_finance' => $k['app_finance_by'] ? self::date(substr((string) $k['app_finance_date'], 0, 10)) : '',
            'management' => $who($k['app_management_by']), 'tgl_management' => $k['app_management_by'] ? self::date(substr((string) $k['app_management_date'], 0, 10)) : '',
            'perusahaan' => config('labmania.expense_coa.company'), 'printed' => (Auth::user()->nm_lengkap ?? '-').', '.now()->format('d-M-Y H:i:s').' / '.$k['no_doc'],
        ];
    }

    /** @param array<string,mixed> $k */
    public static function make(array $k): string
    {
        $data = self::data($k);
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
            $m->WriteHTML(view('pdf.kasbon-pr', $data)->render());

            return $m->Output('', Destination::STRING_RETURN);
        } finally {
            error_reporting($level);
        }
    }
}
