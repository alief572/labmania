<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Cetak dokumen sumber Request Payment yang belum punya cetak sendiri: item Pengajuan Periodik (RE expense periodik_print) dan Invoice PO.
 * Periodik memakai template sendiri beserta lampirannya; template umum (Invoice PO) berisi bagian Informasi (pasangan label-nilai), Informasi Bank, dan kolom tanda tangan; bahan disusun di data*() agar dapat diuji tanpa mPDF.
 */
class RpDocPdf
{
    private static function date(?string $value): string
    {
        return $value && ! str_starts_with($value, '0000') ? Carbon::parse($value)->format('d F Y') : '-';
    }

    private static function num(mixed $v): string
    {
        return number_format((float) $v, 2, '.', ',');
    }

    /** Jadwal item seperti Sendigs: hari ("25", bulanan) -> "Tgl 25"; MM/DD/YYYY (tahunan) atau Y-m-d -> tanggal. */
    private static function jadwal(?string $value): string
    {
        $t = trim((string) $value);
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $t, $m)) {
            return Carbon::create((int) $m[3], (int) $m[1], (int) $m[2])->locale('id')->translatedFormat('j M Y');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $t)) {
            return self::pendek($t);
        }

        return ctype_digit($t) ? 'Tgl '.(int) $t : ($t ?: '-');
    }

    /** Tanggal pendek cetakan Periodik (Sendigs: d-M-y), nama bulan Indonesia. */
    private static function pendek(?string $value): string
    {
        return $value && ! str_starts_with($value, '0000') ? Carbon::parse($value)->locale('id')->translatedFormat('d-M-y') : '-';
    }

    /**
     * Bahan cetak satu item Pengajuan Periodik mengikuti Sendigs expense/periodik_print (permintaan user 21-12-2026). Sendigs menulis nama penanda tangan
     * tetap; di sini Finance = pengaju batch dan Management = penyetuju item. Item yang belum disetujui tidak bertanggal approval.
     *
     * @return array<string,mixed>|null null bila item tidak ada
     */
    public static function dataPeriodik(int $itemId): ?array
    {
        $i = DB::table('tr_pengajuan_rutin_detail as i')->join('tr_pengajuan_rutin as p', 'p.id', '=', 'i.id_pengajuan')->leftJoin('ms_departemen as d', 'd.id', '=', 'p.departement')
            ->leftJoin('users as u', 'u.id_user', '=', 'p.created_by')->leftJoin('users as a', 'a.id_user', '=', 'i.item_approved_by')->where('i.id', $itemId)
            ->first(['i.*', 'p.no_doc', 'p.tanggal_doc', 'd.nama as departemen', 'u.nm_lengkap as pembuat', 'a.nm_lengkap as penyetuju']);
        if (! $i) {
            return null;
        }
        // 0 menunggu, 8 ditolak: keduanya belum disetujui.
        $approved = ! in_array((int) $i->item_status, [0, 8], true);
        $namaCoa = rescue(fn () => Coa::query()->where('no_perkiraan', $i->coa)->value('nama'), null, false);

        return ['view' => 'pdf.pengajuan-periodik', 'font' => 'dejavusans', 'lampiran' => $i->doc_path ? [['nama_file' => $i->doc_nama, 'file_path' => $i->doc_path]] : []]
            + self::wrap('Pengajuan Periodik', (string) $i->no_item, [], [$i->pembuat ?: '', $approved ? ($i->penyetuju ?: '') : ''])
            + ['batch' => $i->no_doc, 'departemen' => $i->departemen ?: '-', 'tanggal' => self::pendek($i->tanggal_doc), 'tanggal_approve' => $approved ? self::pendek($i->item_approved_date) : '-',
                'item' => ['coa' => $namaCoa ? $i->coa.' - '.$namaCoa : $i->coa, 'nama' => $i->nama, 'jadwal' => self::jadwal($i->jadwal), 'budget' => self::rupiah($i->budget), 'nilai' => self::rupiah($i->nilai),
                    'keterangan' => (string) $i->keterangan, 'bank' => $i->bank, 'nama_rekening' => $i->nama_rekening, 'no_rekening' => $i->no_rekening]];
    }

    private static function rupiah(mixed $v): string
    {
        return 'Rp '.number_format((float) $v, 0, ',', '.');
    }

    /** @param array<string,mixed> $inv hasil PoInvoice::find() */
    public static function dataInvoicePo(array $inv): array
    {
        return self::wrap('INVOICE PO', (string) $inv['no_invoice'], [
            'Informasi Invoice' => [['No. Invoice', $inv['no_invoice']], ['No. PO', $inv['no_po']], ['Supplier', $inv['supplier']], ['Termin', ($inv['group'] ?? '-').' ('.$inv['persen'].'%)'],
                ['Tgl Terima', self::date($inv['tgl_terima'])], ['Tgl Invoice', self::date($inv['tgl_invoice'] ?? null)], ['Tgl Faktur Pajak', self::date($inv['tgl_faktur_pajak'] ?? null)], ['Status', $inv['status']]],
            'Nilai ('.$inv['mata_uang'].')' => [['DPP', self::num($inv['dpp'])], ['PPN', self::num($inv['ppn'])], ['Total', self::num($inv['total'])], ['Keterangan', $inv['keterangan'] ?: '-']],
            'Informasi Bank' => [['Bank', $inv['bank'] ?: '-'], ['No. Rekening', $inv['no_rekening'] ?: '-'], ['Nama Rekening', $inv['nama_rekening'] ?: '-']],
        ], []);
    }

    /**
     * @param  array<string,list<array{0:string,1:mixed}>>  $sections
     * @param  list<string>  $signers
     * @return array<string,mixed>
     */
    private static function wrap(string $judul, string $nomor, array $sections, array $signers): array
    {
        return ['judul' => $judul, 'nomor' => $nomor, 'sections' => $sections, 'signers' => $signers, 'perusahaan' => config('labmania.expense_coa.company'),
            'printed' => (Auth::user()->nm_lengkap ?? '-').', '.now()->format('d-M-Y H:i:s').' / '.$nomor];
    }

    /** @param array<string,mixed> $data */
    public static function make(array $data): string
    {
        $level = error_reporting();
        error_reporting($level & ~E_DEPRECATED); // mPDF di PHP 8.5 memunculkan deprecated yang merusak keluaran PDF
        try {
            $tmp = storage_path('app/mpdf');
            if (! is_dir($tmp)) {
                mkdir($tmp, 0775, true);
            }
            $m = new Mpdf(['format' => 'A4', 'orientation' => 'P', 'tempDir' => $tmp, 'default_font' => $data['font'] ?? 'dejavuserif', 'default_font_size' => 9,
                'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 16, 'margin_footer' => 6]);
            $m->SetTitle($data['judul'].' '.$data['nomor']);
            $m->SetAuthor('Labmania');
            $m->SetHTMLFooter('<div style="border-top:0.2mm solid #bbbbbb;padding-top:1.5mm;text-align:right;font-size:8pt;font-weight:bold;font-style:italic;">Printed by : '.e($data['printed']).'</div>');
            $m->WriteHTML(view($data['view'] ?? 'pdf.rp-dokumen', $data)->render());
            ExpensePdf::attachments($m, $data['lampiran'] ?? [], $data['printed']);

            return $m->Output('', Destination::STRING_RETURN);
        } finally {
            error_reporting($level);
        }
    }
}
