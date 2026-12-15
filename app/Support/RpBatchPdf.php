<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * "PDF Dokumen" satu batch Record Request Payment (Sendigs: PDF Dokumen / recDownloadPdf): dokumen sumber tiap pengajuan yang disetujui digabung jadi satu PDF,
 * disusul lampiran PDF pengajuan itu. Beda dari Sendigs (digabung di browser): digabung di server dengan hak pengguna yang sama, memakai route cetak sumber (RpSources::printUrl).
 * Dokumen yang tidak punya cetak, gagal dicetak, atau lampirannya bukan PDF yang dapat dibaca dicatat di halaman akhir, bukan menggagalkan seluruh berkas.
 */
class RpBatchPdf
{
    public const MAX_DOCS = 200;

    /** Isi PDF hasil route cetak sumber (dijalankan di proses ini tanpa middleware; hak dicek di controller sumber); null bila bukan PDF. */
    public static function sourcePdf(string $url): ?string
    {
        $request = Request::create($url, 'GET');
        $route = app('router')->getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        $response = $route->run();
        if (! $response instanceof \Symfony\Component\HttpFoundation\Response) {
            return null;
        }
        $content = (string) $response->getContent();
        $type = (string) $response->headers->get('Content-Type');

        return str_contains($type, 'application/pdf') && str_starts_with($content, '%PDF') ? $content : null;
    }

    /** Isi lampiran PDF yang aman dibaca (di bawah folder unggahan Request Payment), atau null. */
    private static function attachment(object $file): ?string
    {
        $relative = (string) $file->file_path;
        if (! str_starts_with($relative, RequestPayments::FILE_PREFIX) || str_contains($relative, '..') || str_contains($relative, '\\') || strtolower(pathinfo($relative, PATHINFO_EXTENSION)) !== 'pdf') {
            return null;
        }
        $base = realpath((string) config('labmania.document_root'));
        $path = $base ? realpath($base.DIRECTORY_SEPARATOR.$relative) : false;
        if (! $path || ! str_starts_with($path, $base.DIRECTORY_SEPARATOR) || ! is_file($path)) {
            return null;
        }
        $content = (string) file_get_contents($path);

        return str_starts_with($content, '%PDF') ? $content : null;
    }

    /**
     * @param  list<object>  $items  hasil RequestPayments::items() yang disetujui
     * @return array{pdf:?string,skipped:list<string>} pdf null bila tidak satu pun dokumen dapat digabung
     */
    public static function make(array $items): array
    {
        $level = error_reporting();
        error_reporting($level & ~E_DEPRECATED); // mPDF di PHP 8.5 memunculkan deprecated yang merusak keluaran PDF
        $tmp = storage_path('app/mpdf');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0775, true);
        }
        $m = new Mpdf(['format' => 'A4', 'orientation' => 'P', 'tempDir' => $tmp, 'default_font' => 'dejavuserif', 'default_font_size' => 9]);
        $m->SetAuthor('Labmania');
        $files = DB::table('rp_pengajuan_lampiran')->whereIn('id_rp_pengajuan_detail', array_map(fn ($i) => $i->id, $items))->orderBy('id')->get()->groupBy('id_rp_pengajuan_detail');
        $skipped = [];
        $pages = 0;
        $append = function (string $pdf) use ($m, &$pages): void {
            $path = tempnam(sys_get_temp_dir(), 'lmi-rp-');
            try {
                file_put_contents($path, $pdf);
                $count = $m->setSourceFile($path);
                for ($p = 1; $p <= $count; $p++) {
                    $tpl = $m->importPage($p);
                    $size = $m->getTemplateSize($tpl);
                    $m->AddPageByArray(['orientation' => $size['width'] > $size['height'] ? 'L' : 'P', 'sheet-size' => [min($size['width'], $size['height']), max($size['width'], $size['height'])]]);
                    $m->useTemplate($tpl);
                    $pages++;
                }
            } finally {
                @unlink($path);
            }
        };
        try {
            foreach ($items as $item) {
                if (! $item->print_url) {
                    $skipped[] = $item->nomor.' (tidak punya dokumen cetak)';
                } else {
                    try {
                        $pdf = self::sourcePdf($item->print_url);
                        $pdf === null ? $skipped[] = $item->nomor.' (dokumen cetak bukan PDF)' : $append($pdf);
                    } catch (\Throwable $e) {
                        $skipped[] = $item->nomor.' (gagal dicetak)';
                    }
                }
                foreach ($files[$item->id] ?? [] as $file) {
                    try {
                        $pdf = self::attachment($file);
                        $pdf === null ? $skipped[] = $item->nomor.' lampiran '.$file->nama_file.' (bukan PDF, tidak digabung)' : $append($pdf);
                    } catch (\Throwable $e) {
                        $skipped[] = $item->nomor.' lampiran '.$file->nama_file.' (tidak dapat dibaca)';
                    }
                }
            }
            if ($skipped && $pages) {
                $m->AddPageByArray(['orientation' => 'P', 'sheet-size' => 'A4']);
                $m->WriteHTML('<h3>Tidak ikut digabung</h3><ul>'.implode('', array_map(fn ($s) => '<li>'.e($s).'</li>', $skipped)).'</ul>');
            }

            return ['pdf' => $pages ? $m->Output('', Destination::STRING_RETURN) : null, 'skipped' => $skipped];
        } finally {
            error_reporting($level);
        }
    }
}
