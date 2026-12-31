<?php

namespace App\Http\Controllers;

use App\Support\ExpenseLap;
use App\Support\ExpenseReports;
use App\Support\Expenses;
use App\Support\KasbonPr;
use App\Support\Participants;
use App\Support\PelaporanPettyCash;
use App\Support\PengajuanPeriodik;
use App\Support\PrAsset;
use App\Support\PrDepartemen;
use App\Support\PriceSup;
use App\Support\SalesOrder;
use App\Support\SalesOrderCatatan;
use App\Support\TransportInput;
use App\Support\TransportPengajuan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PrivateDocumentController extends Controller
{
    public function __invoke(Request $request, string $source, int $id)
    {
        $definition = config('labmania.documents.'.$source);
        abort_unless(is_array($definition), 404);
        $reportFile = $source === 'expense_report';
        $priceFile = $source === 'price_sup';
        $approvalView = $source === 'expense' && ! Gate::allows('menu', ['pengajuan_biaya', 'View']);
        // Tanda tangan user: pemilik akun boleh membuka miliknya sendiri tanpa hak Master User; user lain wajib punya hak View.
        $ownSignature = $source === 'ttd' && $request->user()?->id_user !== null
            && DB::table($definition['table'])->where('id', $id)->where('id_user', $request->user()->id_user)->exists();
        $prFile = $source === 'pr_departemen';
        // Staf pembelian dan kasbon (hak lihat Metode Pembelian, Input Kasbon, Kasbon List, atau approval kasbon) membuka dokumen PR yang tampil di halaman mereka; hak PR itu sendiri tidak diperlukan.
        $metode = in_array($source, ['pr_departemen', 'pr_asset'], true) && (Gate::allows('menu', ['metode_pembelian', 'View']) || Gate::allows('menu', ['kasbon_pr', 'View'])
            || Gate::allows('menu', ['kasbon_pr_list', 'View']) || KasbonPr::approver());
        if ($source === 'request_payment') {
            // Lampiran Request Payment dapat dibuka pengaju, approver, dan pembaca Record.
            abort_unless(Gate::allows('menu', ['request_payment', 'View']) || Gate::allows('menu', ['approval_request_payment', 'View']) || Gate::allows('menu', ['record_request_payment', 'View']), 403);
        } elseif ($source === 'payment') {
            abort_unless(Gate::allows('menu', ['payment', 'View']) || Gate::allows('menu', ['record_payment', 'View']), 403);
        } elseif ($prFile) {
            abort_unless(Gate::allows('menu', ['pr_departemen', 'View']) || PrDepartemen::approver() || $metode, 403);
        } elseif ($source === 'pr_asset') {
            abort_unless(Gate::allows('menu', ['pr_asset', 'View']) || PrAsset::approver() || $metode, 403);
        } elseif ($source === 'kasbon_pr') {
            abort_unless(Gate::allows('menu', ['kasbon_pr', 'View']) || Gate::allows('menu', ['kasbon_pr_list', 'View']) || KasbonPr::approver(), 403);
        } elseif ($source === 'petty_cash') {
            abort_unless(Gate::allows('menu', ['petty_cash_transaksi', 'View']) || Gate::allows('menu', ['petty_cash_pelaporan', 'View']) || PelaporanPettyCash::approver(), 403);
        } elseif ($source === 'pengajuan_periodik') {
            abort_unless(Gate::allows('menu', ['pengajuan_periodik', 'View']) || PengajuanPeriodik::approver(), 403);
        } elseif ($source === 'transport') {
            abort_unless(Gate::allows('menu', ['transport_input', 'View']) || Gate::allows('menu', ['transport_list', 'View']) || TransportPengajuan::approver(), 403);
        } elseif ($source === 'expense_lap') {
            abort_unless(Gate::allows('menu', ['expense_lap', 'View']) || Gate::allows('menu', ['expense_lap_list', 'View']) || Gate::allows('menu', ['verifikasi_pengembalian_kasbon', 'View']) || ExpenseLap::approver(), 403);
        } elseif ($source === 'so_komentar') {
            SalesOrderCatatan::authorize();
        } elseif ($reportFile) {
            ExpenseReports::authorizeView();
        } elseif ($priceFile) {
            PriceSup::authorizeView();
        } elseif (! $ownSignature) {
            Gate::authorize('menu', [$approvalView ? 'approval_pengajuan_biaya' : $definition['menu'], 'View']);
        }
        $document = DB::table($definition['table'])->where('id', $id)->first();
        abort_unless($document, 404);
        if ($source === 'expense') {
            $header = DB::table('pengajuan_biaya')->where('id', $document->id_pengajuan)->first() ?? abort(404);
            Expenses::access($header->id_penjualan, 'View', $approvalView);
        }
        if ($reportFile) {
            ExpenseReports::find($document->id_expense_report);
        }
        if ($prFile) {
            $metode ? abort_unless(DB::table('pr_departemen')->where('id', $document->id_pr_departemen)->exists(), 404) : PrDepartemen::find($document->id_pr_departemen);
        }
        if ($source === 'pr_asset') {
            $metode ? abort_unless(DB::table('pr_asset_header')->where('id', $document->id)->exists(), 404) : PrAsset::find($document->id);
        }
        if ($source === 'kasbon_pr') {
            KasbonPr::find((int) $document->id_kasbon); // memeriksa pemilik atau hak lihat-semua; 403 bila tidak berhak
        }
        if ($source === 'petty_cash') {
            $pid = DB::table('tr_expense_petty_cash_detail')->where('id', $document->id_detail)->value('id_pencatatan') ?? abort(404);
            \App\Support\ExpensePettyCash::find((int) $pid); // 404 bila hilang; hak lihat sudah dijaga menu di atas
        }
        if ($source === 'pengajuan_periodik') {
            PengajuanPeriodik::find((int) $document->id_pengajuan); // memeriksa departemen atau hak approval; 403 bila tidak berhak
        }
        if ($source === 'transport') {
            TransportInput::find((int) $document->id); // memeriksa pemilik atau hak lihat catatan yang sudah diajukan; 403 bila tidak berhak
        }
        if ($source === 'expense_lap') {
            ExpenseLap::find((int) $document->id_expense); // memeriksa pemilik atau hak lihat-semua; 403 bila tidak berhak
        }
        if ($source === 'bnsp') {
            Participants::person($document->id_quotation_peserta);
        }

        return $this->stream($request, $definition, $document, $id);
    }

    public function salesOrder(Request $request, int $id, string $source, int $documentId)
    {
        Gate::authorize('menu', ['sales_order', 'View']);
        abort_unless(in_array($source, ['quotation', 'confirmation', 'company-confirmation', 'confirmation-history'], true), 404);
        $so = SalesOrder::row($id);
        $definition = config('labmania.documents.'.$source);
        $document = DB::table($definition['table'])->where('id', $documentId)->first() ?? abort(404);
        if ($source === 'confirmation-history') {
            $participant = DB::table('quotation_peserta')->where('id', $document->id_quotation_peserta)->first() ?? abort(404);
            abort_unless((int) $participant->id_quotation === (int) $so->id_quotation && $participant->status === 'deal', 404);
        } else {
            abort_unless((int) $document->id_quotation === (int) $so->id_quotation, 404);
            if ($source === 'confirmation') {
                abort_unless($document->status === 'deal', 404);
            }
        }

        return $this->stream($request, $definition, $document, $documentId);
    }

    private function stream(Request $request, array $definition, object $document, int $id)
    {
        $stored = (string) $document->{$definition['path']};
        abort_if($stored === '', 404);
        $relative = str_replace('\\', '/', ($definition['bare'] ?? false) ? $definition['prefix'].$stored : $stored);
        abort_unless(! str_contains($relative, "\0") && str_starts_with($relative, $definition['prefix']) && ! in_array('..', explode('/', $relative), true), 404);
        $path = false;
        foreach (array_filter([config('labmania.document_root'), config('labmania.legacy_document_root')]) as $root) {
            $base = realpath($root);
            $candidate = $base ? realpath($base.DIRECTORY_SEPARATOR.$relative) : false;
            if ($candidate && str_starts_with($candidate, $base.DIRECTORY_SEPARATOR) && is_file($candidate)) {
                $path = $candidate;
                break;
            }
        }
        abort_unless($path, 404);
        write_log($definition['menu'], 'Unduh', 'Unduh dokumen #'.$id, null, $definition['table'], $id);

        $name = basename((string) $document->{$definition['name']}) ?: 'Dokumen-'.$id;
        if (pathinfo($name, PATHINFO_EXTENSION) === '') {
            $name .= '.'.pathinfo($path, PATHINFO_EXTENSION);
        }

        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private'];
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if ($request->boolean('preview') && in_array($mime, ['application/pdf', 'image/png', 'image/jpeg'], true)) {
            return response()->file($path, $headers + ['Content-Type' => $mime, 'Content-Disposition' => 'inline']);
        }

        return response()->download($path, $name, $headers);
    }
}
