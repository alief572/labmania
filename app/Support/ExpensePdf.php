<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Print Pengajuan (PB-FR-24, PB-NFR-09, UC-78): format mengikuti input/Contoh print out.pdf dan mockup pagePengajuan. Halaman 1 berisi
 * data program, rincian item, posisi budget kategori, rekening berdampingan dengan tanda tangan, dan tanggal approve; halaman berikutnya
 * lampiran unggahan pengaju (gambar disisipkan, PDF digabung per halaman). Semua angka dihitung di server saat cetak dengan fungsi budget
 * yang sama dengan halaman program. Overbudget ikut tercetak sebagai bagian pengajuan (mockup, 01-12-2026).
 */
class ExpensePdf
{
    private const MAX_W = 175.0;

    private const MAX_H = 235.0;

    /** Angka rupiah Labmania tanpa "Rp" (titik ribuan). */
    public static function angka(string|int|float|null $value): string
    {
        return number_format((float) ($value ?? 0), 0, ',', '.');
    }

    public static function qty(string|int|float|null $value): string
    {
        return rtrim(rtrim(number_format((float) ($value ?? 0), 2, ',', '.'), '0'), ',');
    }

    /** @return array<string, mixed> bahan dokumen cetak; dipisah dari PDF agar dapat diuji tanpa mPDF. */
    public static function data(object $h): array
    {
        $p = Sales::program((int) $h->id_penjualan);
        $budget = Expenses::budget($p->id, $h->tipe_biaya);
        $items = collect($budget['items'])->keyBy('key');
        $details = DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $h->id)->orderBy('id')->get();
        $rows = $details->map(function ($d) use ($items) {
            $item = $items->get($d->id_penjualan_biaya ? 'c'.$d->id_penjualan_biaya : (! empty($d->id_ob_detail) ? 'o'.$d->id_ob_detail : 'x'.$d->id));
            $costing = (bool) $d->id_penjualan_biaya;

            return ['item' => $d->item, 'luar' => ! $costing, 'ob' => (string) $d->nominal_overbudget, 'estimasi_qty' => $costing && $item ? $item['qty'] : null, 'estimasi_harga' => $costing && $item ? $item['harga'] : null,
                'total_budget' => $item['budget'] ?? $d->total, 'qty' => $d->qty, 'harga' => $d->harga, 'total' => $d->total,
                'sisa_qty' => $costing && $item ? (string) BigDecimal::of($item['qty'])->minus($item['qty_terpakai']) : null, 'sisa_budget' => $item['sisa'] ?? '0.00'];
        })->all();
        $company = $p->id_customer ? DB::table('master_customer')->where('id_customer', $p->id_customer)->first() : null;
        $customer = $company?->name_customer ?? 'Public';
        $sales = DB::table('quotation as q')->join('ms_user_karyawan as s', 's.id', '=', 'q.id_sales')->where('q.id_penjualan', $p->id)->where('q.status', 'deal')->distinct()->pluck('s.nama')->implode(', ');
        $kind = $h->jenis === 'kasbon' ? 'Kasbon' : 'Direct Payment';
        $category = $h->tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost';
        $approver = $h->approved_by ? DB::table('users')->where('id_user', $h->approved_by)->value('nm_lengkap') : null;
        $role = $h->approved_by ? DB::table('user_groups as u')->join('groups as g', 'g.id_group', '=', 'u.id_group')->where('u.id_user', $h->approved_by)->orderBy('g.id_group')->pluck('g.nm_group')->implode(', ') : '';
        $printed = now()->locale('id');
        $tgl = fn (?string $d) => $d ? Carbon::parse($d)->locale('id')->translatedFormat('j F Y') : '';
        $files = DB::table('pengajuan_biaya_lampiran')->where('id_pengajuan', $h->id)->orderBy('id')->get(['nama_file', 'file_path'])->map(fn ($f) => (array) $f)->all();

        return ['judul' => 'Print '.$kind.' - '.$h->nomor, 'nomor' => $h->nomor, 'kind' => $kind, 'category' => $category,
            'program' => ['nomor' => Sales::display($p), 'customer' => $customer, 'alamat' => $company?->address_office ?: '-', 'judul' => Sales::title((int) $p->id_master_program),
                'trainer' => DB::table('ms_trainer')->where('id', $p->id_trainer)->value('nama') ?: '-', 'sales' => $sales ?: '-',
                'waktu' => '('.$tgl($p->tgl_mulai).') - ('.$tgl($p->tgl_selesai ?: $p->tgl_mulai).')', 'lokasi' => $p->lokasi ?: '-'],
            'keterangan' => $h->deskripsi, 'keperluan' => $customer.', '.Sales::display($p).', '.$kind.' '.$category,
            'rows' => $rows, 'total' => Expenses::money($h->total), 'total_qty' => (string) $details->reduce(fn ($c, $d) => $c->plus((string) $d->qty), BigDecimal::zero())->toScale(2),
            'overbudget' => ['nominal' => Expenses::money($h->nominal_overbudget ?? 0), 'dalam' => (string) BigDecimal::of((string) $h->total)->minus((string) ($h->nominal_overbudget ?? 0)), 'alasan' => $h->alasan_overbudget], 'posisi' => ['budget' => $budget['budget'], 'aktual' => $budget['aktual'], 'pengajuan' => Expenses::money($h->total), 'sisa' => $budget['sisa']],
            'rekening' => ['bank' => $h->bank, 'nomor' => $h->no_rekening, 'nama' => $h->nama_rekening],
            'pengaju' => DB::table('users')->where('id_user', $h->request_by)->value('nm_lengkap'), 'tgl_pengajuan' => $tgl($h->tanggal),
            'tgl_dibutuhkan' => $tgl($h->tgl_dibutuhkan ?? null) ?: '-',
            'penyetuju' => $approver, 'tgl_approve' => $h->approved_date ? $tgl($h->approved_date) : '', 'jam_approve' => $h->approved_date ? Carbon::parse($h->approved_date)->format('H:i:s') : '',
            'role_penyetuju' => $role ?: 'Manajemen', 'posisi_per' => $tgl(today()->toDateString()),
            'printed' => (Auth::user()->nm_lengkap ?? '-').', '.$printed->isoFormat('dddd, D MMMM YYYY [[]HH:mm:ss[]]').' / '.$h->nomor,
            'lampiran' => $files];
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
            $m->SetTitle($data['judul']);
            $m->SetAuthor('Labmania');
            // Footer seperti contoh: garis atas, tebal miring, rata kanan.
            $footer = '<div style="border-top:0.2mm solid #bbbbbb;padding-top:1.5mm;text-align:right;font-size:8pt;font-weight:bold;font-style:italic;">Printed by : '.e($data['printed']).'</div>';
            $m->SetHTMLFooter($footer);
            $m->WriteHTML(view('pdf.pengajuan-biaya', $data)->render());
            self::attachments($m, $data['lampiran'], $data['printed']);

            return $m->Output('', Destination::STRING_RETURN);
        } finally {
            error_reporting($level);
        }
    }

    public static function attachments(Mpdf $m, array $files, string $printed): void
    {
        $total = count($files);
        foreach ($files as $n => $f) {
            $caption = 'Lampiran '.($n + 1).' dari '.$total.': '.$f['nama_file'];
            $heading = '<p style="font-size:11pt;margin:0 0 3mm 0;">Lampiran '.($n + 1).' dari '.$total.': <b>'.e($f['nama_file']).'</b></p>';
            try {
                $path = QuotationFiles::storedPath((string) $f['file_path']);
                match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                    'pdf' => self::addPdf($m, $path, $caption, $printed),
                    'jpg', 'jpeg', 'png' => self::addImage($m, $path, $heading),
                    default => throw new \RuntimeException('Jenis berkas tidak dapat ditampilkan'),
                };
            } catch (\Throwable $e) {
                $m->AddPage();
                $m->WriteHTML($heading.'<p style="font-size:10pt;">Berkas lampiran tidak dapat disisipkan ('.e($e->getMessage()).').</p>');
            }
        }
    }

    private static function addImage(Mpdf $m, string $path, string $heading): void
    {
        $size = @getimagesize($path);
        if (! $size || $size[0] < 1 || $size[1] < 1) {
            throw new \RuntimeException('Gambar tidak valid');
        }
        $ratio = $size[0] / $size[1];
        $w = min(self::MAX_W, self::MAX_H * $ratio);
        $m->AddPage();
        $m->WriteHTML($heading.'<div style="text-align:center;"><img src="'.$path.'" style="width:'.round($w, 1).'mm;height:'.round($w / $ratio, 1).'mm;"></div>');
    }

    private static function addPdf(Mpdf $m, string $path, string $caption, string $printed): void
    {
        $pages = $m->setSourceFile($path);
        for ($i = 1; $i <= $pages; $i++) {
            $tpl = $m->importPage($i);
            $s = $m->getTemplateSize($tpl);
            $m->AddPageByArray(['orientation' => $s['width'] > $s['height'] ? 'L' : 'P', 'sheet-size' => [$s['width'], $s['height']],
                'margin-left' => 0, 'margin-right' => 0, 'margin-top' => 0, 'margin-bottom' => 0]);
            $m->useTemplate($tpl);
            $m->SetFont('dejavusans', '', 6.5);
            $m->SetTextColor(110, 115, 144);
            if ($i === 1) {
                $m->Text(5, 4, $caption);
            }
            $m->Text(5, $s['height'] - 3, 'Printed by : '.$printed);
            $m->SetTextColor(3, 6, 55);
        }
    }
}
