<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/** Cetak "PURCHASE ORDER" (RE purchase_order print2): identitas perusahaan, supplier, tabel barang, total, Syarat & Ketentuan, keterangan, tanda tangan. PDF dibuat server. */
class PurchaseOrderPdf
{
    /** Syarat dan ketentuan dari dokumen PO Sendigs (diringkas tanpa baris ganda); USULAN, perlu dikonfirmasi BA. */
    public const TERMS = [
        'Cantumkan nomor PO ini dalam surat jalan, faktur/kwitansi, dan semua dokumen yang berkaitan.',
        'Cantumkan nomor dan nama rekening untuk pembayaran secara lengkap (beserta nama bank) pada invoice.',
        'Perusahaan kami berhak membatalkan PO ini jika barang tidak sesuai spesifikasi pada PO atau keterlambatan pengiriman melebihi 1 (satu) minggu tanpa alasan yang dapat diterima.',
        'Penjual wajib mengganti barang tanpa biaya tambahan jika terdapat kesalahan material.',
        'Penjual wajib mengirim kembali PO yang sudah ditandatangani dan distempel sebagai konfirmasi, paling lambat 2 (dua) hari kerja.',
        'Penjual wajib mematuhi semua syarat dan ketentuan perusahaan kami.',
        'Aturan perpajakan berlaku sesuai aturan perpajakan Indonesia.',
        'Dokumen tagihan diserahkan setelah penerimaan barang dan/atau jasa.',
        'Jangka waktu pembayaran terhitung sejak faktur kami terima (disertai tanda terima dari perusahaan kami).',
    ];

    /** @param  array<string,mixed>  $po  hasil PurchaseOrder::find()  @return array<string,mixed> */
    public static function data(array $po): array
    {
        $num = fn (mixed $v, int $d = 2) => number_format((float) $v, $d, '.', ',');
        $supplier = DB::table('ms_supplier')->where('id', $po['id_supplier'])->first();

        return [
            'perusahaan' => config('labmania.expense_coa.company'), 'po' => $po, 'supplier' => $supplier,
            'tanggal' => PurchaseOrder::dateLabel($po['tanggal']), 'kirim' => PurchaseOrder::dateLabel($po['tanggal_diharapkan']),
            'pr' => implode(', ', array_unique(array_column($po['items'], 'no_pr'))),
            'items' => array_map(fn ($i) => ['kode' => $i['kode'], 'nama' => $i['nama'].($i['deskripsi'] !== '' ? ' - '.$i['deskripsi'] : ''), 'unit' => (string) $i['unit'],
                'qty_pack' => $num((float) $i['qty'] * (float) $i['konversi']), 'pack' => (string) ($i['unit_packing'] ?? ''), 'harga' => $num($i['harga']), 'qty' => $num($i['qty']),
                'diskon' => $num($i['disc_nilai']), 'total' => $num($i['gross'])], $po['items']),
            'subtotal' => $num($po['subtotal']), 'kirim_biaya' => $num($po['biaya_kirim']), 'diskon' => $num($po['total_diskon']), 'ppn' => $num($po['total_ppn']), 'grand' => $num($po['grand_total']),
            'top' => array_map(fn ($t) => ['group' => $t['group_top'], 'persen' => $t['persen'], 'nilai' => $num($t['nilai']), 'keterangan' => $t['keterangan']], $po['top']),
            'terms' => self::TERMS, 'printed' => (Auth::user()->nm_lengkap ?? '-').', '.now()->format('d-M-Y H:i:s'),
        ];
    }

    /** @param array<string,mixed> $po */
    public static function make(array $po): string
    {
        $data = self::data($po);
        $level = error_reporting();
        error_reporting($level & ~E_DEPRECATED);
        try {
            $tmp = storage_path('app/mpdf');
            if (! is_dir($tmp)) {
                mkdir($tmp, 0775, true);
            }
            $m = new Mpdf(['format' => 'A4', 'orientation' => 'P', 'tempDir' => $tmp, 'default_font' => 'dejavuserif', 'default_font_size' => 8,
                'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 16, 'margin_footer' => 6]);
            $m->SetTitle('PURCHASE ORDER '.$po['no_surat']);
            $m->SetAuthor('Labmania');
            $m->SetHTMLFooter('<div style="border-top:0.2mm solid #bbbbbb;padding-top:1.5mm;text-align:right;font-size:7pt;font-style:italic;">Printed by : '.e($data['printed']).' | Halaman {PAGENO}</div>');
            if ($po['closed'] || $po['status'] !== 'disetujui') {
                $m->SetWatermarkText($po['closed'] ? 'CLOSED' : 'BELUM DISETUJUI', 0.08);
                $m->showWatermarkText = true;
            }
            $m->WriteHTML(view('pdf.purchase-order', $data)->render());

            return $m->Output('', Destination::STRING_RETURN);
        } finally {
            error_reporting($level);
        }
    }
}
