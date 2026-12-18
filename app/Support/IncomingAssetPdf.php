<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/** Cetak "TANDA TERIMA BARANG" aset (RE print_incoming_assets): A4 landscape, tabel barang dengan Pemeriksa, tanda tangan QC Inspector. PDF dibuat server. */
class IncomingAssetPdf
{
    /** @param  array<string,mixed>  $d  hasil IncomingAsset::find()  @return array<string,mixed> */
    public static function data(array $d): array
    {
        return ['perusahaan' => config('labmania.expense_coa.company'), 'kode' => $d['kode_trans'], 'po' => $d['no_po'], 'pic' => $d['pic'],
            'tanggal' => Carbon::parse($d['tanggal'])->locale('id')->translatedFormat('d F Y'), 'note' => (string) $d['note'],
            'items' => array_map(fn ($i) => ['nama' => mb_strtoupper($i['nama']), 'qty' => number_format($i['qty'], 0, ',', '.').' Unit'.($i['diterima'] === 'N' ? ' (tidak diterima)' : ''),
                'keterangan' => $i['catatan'] ?: '-', 'pemeriksa' => $i['pemeriksa'] ?: '-'], $d['items']),
            'printed' => (Auth::user()->nm_lengkap ?? '-').', '.now()->format('d-M-Y H:i:s').' / '.$d['kode_trans']];
    }

    /** @param array<string,mixed> $d */
    public static function make(array $d): string
    {
        $data = self::data($d);
        $level = error_reporting();
        error_reporting($level & ~E_DEPRECATED);
        try {
            $tmp = storage_path('app/mpdf');
            if (! is_dir($tmp)) {
                mkdir($tmp, 0775, true);
            }
            $m = new Mpdf(['format' => 'A4', 'orientation' => 'L', 'tempDir' => $tmp, 'default_font' => 'dejavuserif', 'default_font_size' => 9,
                'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 16, 'margin_footer' => 6]);
            $m->SetTitle('TANDA TERIMA BARANG '.$data['kode']);
            $m->SetAuthor('Labmania');
            $m->SetHTMLFooter('<div style="border-top:0.2mm solid #bbbbbb;padding-top:1.5mm;text-align:right;font-size:8pt;font-style:italic;">Printed by : '.e($data['printed']).'</div>');
            $m->WriteHTML(view('pdf.incoming-asset', $data)->render());

            return $m->Output('', Destination::STRING_RETURN);
        } finally {
            error_reporting($level);
        }
    }
}
