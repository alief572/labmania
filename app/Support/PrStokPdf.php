<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Cetak "PR STOK" (BR-PRS-17): No. PR, tanggal PR, tanggal dibutuhkan; baris per barang dengan spesifikasi, kategori, stok, kebutuhan, permintaan (pack), harga, total; grand total.
 * Beda dari Sendigs (F-PRS-17): PDF, angka diambil dari snapshot PR (bukan satu baris stok/budget sembarang), penyetuju dan tanggal persetujuan sebenarnya.
 */
class PrStokPdf
{
    private static function date(?string $value): string
    {
        return $value && $value !== '0000-00-00' ? Carbon::parse($value)->format('d-M-Y') : '-';
    }

    private static function qty(mixed $v): string
    {
        return rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.') ?: '0';
    }

    /** @return array<string, mixed> bahan dokumen cetak; dipisah dari PDF agar dapat diuji tanpa mPDF. */
    public static function data(object $h): array
    {
        $kategori = (string) DB::table('accessories_category')->where('id', $h->id_category)->value('nm_category');
        $rows = PrStok::items((int) $h->id)->map(fn ($i) => [
            'nama' => mb_strtoupper((string) $i->stock_name), 'spec' => mb_strtoupper((string) $i->spec), 'tipe' => mb_strtoupper($kategori),
            'stok' => self::qty($i->stok), 'kebutuhan' => self::qty($i->kebutuhan), 'qty' => self::qty($i->qty), 'satuan' => mb_strtoupper((string) $i->satuan),
            'pack' => self::qty($i->qty_pack), 'packing' => mb_strtoupper((string) $i->packing),
            'harga' => number_format((float) $i->harga, 0, '.', ','), 'total' => number_format((float) $i->qty * (float) $i->harga, 0, '.', ','),
            'status' => $i->status_app === 'Y' ? 'Approved' : ($i->status_app === 'D' ? 'Rejected' : 'Waiting'), 'note' => (string) $i->note,
        ])->all();
        $people = DB::table('users')->whereIn('id_user', array_filter([$h->created_by, $h->app_by]))->pluck('nm_lengkap', 'id_user');

        return [
            'judul' => 'PR STOK', 'nomor' => $h->no_pr, 'pengajuan' => $h->no_pengajuan, 'tingkat' => $h->tingkat_pr === 'urgent' ? 'Urgent' : 'Normal', 'kategori' => mb_strtoupper($kategori),
            'tanggal' => self::date($h->tgl_pr), 'dibutuhkan' => self::date($h->tgl_dibutuhkan), 'rows' => $rows,
            'total' => number_format((float) $h->nilai_pengajuan, 0, '.', ','),
            'pembuat' => (string) ($people[$h->created_by] ?? ''), 'penyetuju' => $h->app_by ? (string) ($people[$h->app_by] ?? '') : '',
            'tgl_setuju' => $h->app_by ? self::date(substr((string) $h->app_date, 0, 10)) : '',
            'perusahaan' => config('labmania.expense_coa.company'),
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
            $m = new Mpdf(['format' => 'A4', 'orientation' => 'L', 'tempDir' => $tmp, 'default_font' => 'dejavuserif', 'default_font_size' => 9,
                'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 16, 'margin_footer' => 6]);
            $m->SetTitle($data['judul'].' '.$data['nomor']);
            $m->SetAuthor('Labmania');
            $m->SetHTMLFooter('<div style="border-top:0.2mm solid #bbbbbb;padding-top:1.5mm;text-align:right;font-size:8pt;font-weight:bold;font-style:italic;">Printed by : '.e($data['printed']).'</div>');
            $m->WriteHTML(view('pdf.pr-stok', $data)->render());

            return $m->Output('', Destination::STRING_RETURN);
        } finally {
            error_reporting($level);
        }
    }
}
