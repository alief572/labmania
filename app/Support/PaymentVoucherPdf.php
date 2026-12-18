<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/** Voucher Bukti Bank Keluar (PAY-FR-15): nomor BBK, tanggal, jurnal dengan total, tanda tangan dari konfigurasi. */
class PaymentVoucherPdf
{
    public const MIN_ROWS = 7;

    public static function make(array $data): string
    {
        $payment = $data['payment'];
        if ($data['jurnal'] === []) {
            abort(422, 'Jurnal payment belum tersedia.');
        }
        $debit = array_reduce($data['jurnal'], fn ($sum, $r) => $sum + (float) $r->debit, 0.0);
        $credit = array_reduce($data['jurnal'], fn ($sum, $r) => $sum + (float) $r->kredit, 0.0);
        $view = ['payment' => $payment, 'jurnal' => $data['jurnal'], 'docs' => $data['docs'], 'tanggal' => Carbon::parse($payment->tgl_bayar)->isoFormat('D MMMM YYYY'),
            'blank' => max(0, self::MIN_ROWS - count($data['jurnal'])), 'debit' => $debit, 'kredit' => $credit, 'sign' => config('labmania.payment.penandatangan'),
            'printed' => (Auth::user()->nm_lengkap ?? '-').', '.now()->isoFormat('dddd, D MMMM YYYY [[]HH:mm:ss[]]').' / '.$payment->no_payment];
        $level = error_reporting();
        error_reporting($level & ~E_DEPRECATED); // mPDF di PHP 8.5 memunculkan deprecated yang merusak keluaran PDF
        try {
            $tmp = storage_path('app/mpdf');
            if (! is_dir($tmp)) {
                mkdir($tmp, 0775, true);
            }
            $m = new Mpdf(['format' => 'A4', 'orientation' => 'P', 'tempDir' => $tmp, 'default_font' => 'dejavuserif', 'default_font_size' => 9,
                'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 16, 'margin_footer' => 6]);
            $m->SetTitle('Bukti Bank Keluar '.$payment->bbk_no);
            $m->SetAuthor('Labmania');
            $m->SetHTMLFooter('<div style="border-top:0.2mm solid #bbbbbb;padding-top:1.5mm;text-align:right;font-size:8pt;font-style:italic;">Printed by : '.e($view['printed']).'</div>');
            $m->WriteHTML(view('pdf.payment-voucher', $view)->render());

            return $m->Output('', Destination::STRING_RETURN);
        } finally {
            error_reporting($level);
        }
    }
}
