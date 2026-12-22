<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Cetak "LAPORAN EXPENSE" (RE expense expense_print): Informasi, Detail Realisasi, Informasi Bank, tanda tangan.
 * Beda dari Sendigs: nama dan tanggal penyetuju Finance dan Management sebenarnya; angka dari snapshot dokumen.
 */
class ExpenseLapPdf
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
     * Bahan dokumen cetak dari hasil ExpenseLap::find(); dipisah dari PDF agar dapat diuji tanpa mPDF.
     *
     * @param  array<string,mixed>  $e
     * @return array<string,mixed>
     */
    public static function data(array $e): array
    {
        $who = fn ($id) => $id ? (string) ($e['people'][$id] ?? '') : '';
        $rows = array_map(fn ($l) => ['tanggal' => self::date($l['tanggal']), 'deskripsi' => (string) $l['deskripsi'], 'qty' => self::num($l['qty']), 'harga' => self::num($l['harga']),
            'total' => self::num($l['total']), 'coa' => trim($l['coa'].' - '.$l['nm_coa'], ' -'), 'keterangan' => (string) $l['keterangan'],
            'spesifikasi' => (string) ($l['spesifikasi'] ?? ''), 'kasbon_awal' => isset($l['kasbon_qty']) ? self::num($l['kasbon_qty']).' x '.self::num($l['kasbon_harga']) : ''], $e['lines']);

        return [
            'judul' => $e['jenis'] === 'kasbon' ? 'EXPENSE REPORT' : 'DIRECT EXPENSE', 'nomor' => $e['no_doc'], 'jenis' => $e['jenis_label'], 'no_kasbon' => (string) $e['no_kasbon'],
            'pembuat' => (string) $e['nama'], 'tanggal' => self::date($e['tgl_doc']), 'informasi' => $e['informasi'], 'rows' => $rows, 'total_expense' => self::num($e['total_expense']),
            'ppn' => (float) ($e['ppn'] ?? 0) ? self::num($e['ppn']) : '', 'pph' => (float) ($e['pph'] ?? 0) ? self::num($e['pph']) : '', 'pph_jenis' => (string) ($e['pph_jenis'] ?? '23'),
            'dibayar' => self::num((float) $e['total_expense'] + (float) ($e['ppn'] ?? 0)), 'total_kasbon' => self::num($e['total_kasbon']), 'selisih' => self::num($e['selisih']), 'ada_kasbon' => $e['jenis'] === 'kasbon', 'keterangan_selisih' => (string) $e['keterangan_selisih'],
            'bank' => (string) $e['bank'], 'no_rekening' => (string) $e['no_rekening'], 'nama_rekening' => (string) $e['nama_rekening'], 'status' => $e['phase_label'],
            'tgl_buat' => self::date(substr((string) $e['created_date'], 0, 10)),
            'finance' => $who($e['app_finance_by']), 'tgl_finance' => $e['app_finance_by'] ? self::date(substr((string) $e['app_finance_date'], 0, 10)) : '',
            'management' => $who($e['app_management_by']), 'tgl_management' => $e['app_management_by'] ? self::date(substr((string) $e['app_management_date'], 0, 10)) : '',
            'perusahaan' => config('labmania.expense_coa.company'), 'printed' => (Auth::user()->nm_lengkap ?? '-').', '.now()->format('d-M-Y H:i:s').' / '.$e['no_doc'],
        ];
    }

    /** @param array<string,mixed> $e */
    public static function make(array $e): string
    {
        $data = self::data($e);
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
            $m->WriteHTML(view('pdf.expense-lap', $data)->render());

            return $m->Output('', Destination::STRING_RETURN);
        } finally {
            error_reporting($level);
        }
    }
}
