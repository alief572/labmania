<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/** Cetak "INCOMING BARANG STOK" (RE incoming_stok print_incoming_stok): header penerimaan, tabel barang, tanda tangan Disiapkan dan Penerima. PDF dibuat server. */
class IncomingStokPdf
{
    /**
     * @param  array<string,mixed>  $d  hasil IncomingStok::find()
     * @return array<string,mixed>
     */
    public static function data(array $d): array
    {
        return ['judul' => 'INCOMING BARANG STOK', 'perusahaan' => config('labmania.expense_coa.company'), 'kode' => $d['kode_trans'], 'dokumen' => mb_strtoupper(trim($d['no_dokumen'].($d['no_pr'] && $d['no_pr'] !== $d['no_dokumen'] ? ' / '.$d['no_pr'] : ''))),
            'gudang' => mb_strtoupper($d['gudang']), 'tanggal' => Carbon::parse($d['tanggal'])->locale('id')->translatedFormat('d F Y'), 'pic' => $d['pic'], 'note' => (string) $d['note'], 'sumber' => $d['sumber_label'],
            'items' => array_map(fn ($i) => ['nama' => $i['nama'], 'qty' => number_format((float) $i['qty'], 2), 'unit' => mb_strtoupper((string) $i['unit']), 'keterangan' => (string) $i['keterangan']], $d['items']),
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
            $m = new Mpdf(['format' => 'A4', 'orientation' => 'P', 'tempDir' => $tmp, 'default_font' => 'dejavuserif', 'default_font_size' => 9,
                'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 16, 'margin_footer' => 6]);
            $m->SetTitle($data['judul'].' '.$data['kode']);
            $m->SetAuthor('Labmania');
            $m->SetHTMLFooter('<div style="border-top:0.2mm solid #bbbbbb;padding-top:1.5mm;text-align:right;font-size:8pt;font-weight:bold;font-style:italic;">Printed by : '.e($data['printed']).'</div>');
            $m->WriteHTML(view('pdf.incoming-stok', $data)->render());

            return $m->Output('', Destination::STRING_RETURN);
        } finally {
            error_reporting($level);
        }
    }
}
