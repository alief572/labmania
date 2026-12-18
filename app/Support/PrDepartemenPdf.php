<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Cetak "PR DEPARTEMEN" (PRD-FR-13, asal BR-50): nomor PR bila ada, kalau tidak nomor pengajuan; nama barang, spesifikasi, dan keterangan huruf besar;
 * qty dua desimal, harga dan total tanpa desimal; tanggal d-M-Y. Nilai yang dicetak adalah nilai yang diajukan (bukan revisi approver).
 */
class PrDepartemenPdf
{
    private static function date(?string $value): string
    {
        return $value && $value !== '0000-00-00' ? Carbon::parse($value)->format('d-M-Y') : 'not set';
    }

    /** @return array<string, mixed> bahan dokumen cetak; dipisah dari PDF agar dapat diuji tanpa mPDF. */
    public static function data(object $h): array
    {
        $items = DB::table('pr_departemen_detail as i')->leftJoin('ms_satuan as s', 's.id', '=', 'i.id_satuan')->where('i.id_pr_departemen', $h->id)
            ->orderBy('i.id')->get(['i.nm_barang', 'i.spec', 'i.qty', 'i.harga', 'i.id_coa', 'i.tanggal', 'i.keterangan', 's.code as satuan']);
        $coa = PrDepartemen::coaLabels($items->pluck('id_coa')->unique()->all());
        $rows = $items->map(fn ($i) => [
            'nama' => mb_strtoupper((string) $i->nm_barang), 'spec' => mb_strtoupper((string) $i->spec), 'qty' => number_format((float) $i->qty, 2, '.', ','),
            'satuan' => mb_strtoupper((string) $i->satuan), 'coa' => $coa[(int) $i->id_coa] ?? ((string) $i->id_coa ?: '-'),
            'harga' => number_format((float) $i->harga, 0, '.', ','), 'total' => number_format((float) $i->harga * (float) $i->qty, 0, '.', ','),
            'tanggal' => self::date($i->tanggal), 'keterangan' => mb_strtoupper((string) $i->keterangan),
        ])->all();
        $people = DB::table('users')->whereIn('id_user', array_filter([$h->created_by, $h->app_management_by]))->pluck('nm_lengkap', 'id_user');
        $number = $h->no_pr ?: $h->no_pengajuan;
        $printed = now();

        return [
            'judul' => 'PR DEPARTEMEN', 'nomor' => $number, 'tingkat' => $h->tingkat_pr === 'urgent' ? 'Urgent' : 'Normal', 'keterangan' => $h->project_name,
            'departemen' => (string) DB::table('ms_departemen')->where('id', $h->id_departemen)->value('nama'),
            'pembuat' => (string) ($people[$h->created_by] ?? ''), 'penyetuju' => $h->app_management_by ? (string) ($people[$h->app_management_by] ?? '') : '',
            'tanggal' => self::date(substr((string) $h->created_date, 0, 10)), 'rows' => $rows,
            'total' => number_format(array_sum(array_map(fn ($r) => (float) str_replace(',', '', $r['total']), $rows)), 0, '.', ','),
            'bank' => array_filter(['Bank' => $h->bank_name, 'No. Rekening' => $h->bank_account_no, 'Atas Nama' => $h->bank_account_name]),
            'perusahaan' => config('labmania.expense_coa.company'),
            'printed' => (Auth::user()->nm_lengkap ?? '-').', '.$printed->format('d-M-Y H:i:s').' / '.$number,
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
            $m->WriteHTML(view('pdf.pr-departemen', $data)->render());

            return $m->Output('', Destination::STRING_RETURN);
        } finally {
            error_reporting($level);
        }
    }
}
