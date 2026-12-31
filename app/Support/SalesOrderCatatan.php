<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Catatan Request Invoice dan komentar Sales Order (SO-FR-28, SO-FR-29). Append-only: tidak ada ubah atau hapus versi. */
class SalesOrderCatatan
{
    /** Yang boleh membaca dan menulis: user yang dapat membuka Sales Order atau Invoicing (usulan, Q-SO-08). */
    public static function authorize(): void
    {
        abort_unless(Gate::allows('menu', ['sales_order', 'View']) || Gate::allows('menu', ['invoicing', 'View']), 403);
    }

    /** Isi panel; null untuk SO gratis karena tidak pernah ditagih. */
    public static function panel(int $id): ?array
    {
        $so = SalesOrder::row($id);
        if (Quotation::gratis(Quotation::row($so->id_quotation))) {
            return null;
        }
        $rows = fn (string $table, array $columns) => DB::table($table.' as x')->leftJoin('users as u', 'u.id_user', '=', 'x.created_by')->where('x.id_sales_order', $id)->orderBy('x.id')
            ->get(['x.id', ...$columns, 'x.created_date as waktu', 'u.nm_lengkap as nama']);

        return ['id' => $id, 'nomor' => Sales::display($so), 'bisa' => $so->status !== 'batal',
            'versi' => $rows('sales_order_catatan', ['x.catatan as teks']), 'komentar' => $rows('sales_order_komentar', ['x.komentar as teks', 'x.nama_file'])];
    }

    public static function tulis(int $id, string $teks): void
    {
        DB::transaction(function () use ($id, $teks) {
            $so = self::terbuka($id, 'catatan');
            $teks = trim($teks);
            $lama = DB::table('sales_order_catatan')->where('id_sales_order', $id)->orderByDesc('id')->value('catatan');
            if ($teks === $lama) {
                return;
            }
            DB::table('sales_order_catatan')->insert(['id_sales_order' => $id, 'catatan' => $teks, 'created_by' => Auth::id(), 'created_date' => now()]);
            self::baca($id);
            write_log('Quotation', $lama === null ? 'Tambah' : 'Edit', 'Catatan request invoice '.Sales::display($so).($lama === null ? ' ditulis' : ' diubah'),
                ['sub_module' => 'Sales Order', 'old' => ['catatan' => $lama], 'new' => ['catatan' => $teks]], 'sales_order', $id, $so->nomor);
        });
    }

    public static function komentar(int $id, string $teks, ?UploadedFile $file): void
    {
        $stored = null;
        try {
            DB::transaction(function () use ($id, $teks, $file, &$stored) {
                $so = self::terbuka($id, 'komentar');
                $stored = $file ? QuotationFiles::store($file, true, 'uploads/sales_order_komentar/') : null;
                DB::table('sales_order_komentar')->insert(['id_sales_order' => $id, 'komentar' => trim($teks), 'file_lampiran' => $stored['path'] ?? null, 'nama_file' => $stored['name'] ?? null,
                    'created_by' => Auth::id(), 'created_date' => now()]);
                self::baca($id);
                write_log('Quotation', 'Tambah', 'Komentar di '.Sales::display($so), ['sub_module' => 'Sales Order', 'new' => ['komentar' => trim($teks), 'lampiran' => $stored['name'] ?? null]], 'sales_order', $id, $so->nomor);
            });
        } catch (\Throwable $e) {
            if ($stored) {
                QuotationFiles::discard([$stored]);
            }
            throw $e;
        }
    }

    /** Dipanggil saat user membuka detail SO atau Add Invoicing; penanda SO itu hilang untuk user ini. */
    public static function baca(int $id): void
    {
        DB::table('sales_order_baca')->updateOrInsert(['id_sales_order' => $id, 'id_user' => Auth::id()], ['dibaca_date' => now()]);
    }

    /** Penanda catatan / komentar dari user lain sejak terakhir dibaca; detik yang sama tetap ditandai agar tidak ada yang terlewat. @return array<int, string> id SO => teks penanda */
    public static function penanda(array $ids): array
    {
        $baca = DB::table('sales_order_baca')->whereIn('id_sales_order', $ids)->where('id_user', Auth::id())->pluck('dibaca_date', 'id_sales_order');
        $semua = fn (string $table) => DB::table($table)->whereIn('id_sales_order', $ids)->get(['id_sales_order', 'created_by', 'created_date'])->groupBy('id_sales_order');
        $baru = fn ($rows, int $id) => ($rows[$id] ?? collect())->filter(fn ($x) => (int) $x->created_by !== (int) Auth::id() && (! isset($baca[$id]) || $x->created_date >= $baca[$id]))->count();
        [$catatan, $komentar] = [$semua('sales_order_catatan'), $semua('sales_order_komentar')];
        $out = [];
        foreach ($ids as $id) {
            $n = $baru($komentar, $id);
            $teks = array_filter([$baru($catatan, $id) ? ($catatan[$id]->count() > 1 ? 'Catatan diubah' : 'Catatan baru') : null, $n ? $n.' komentar baru' : null]);
            if ($teks) {
                $out[$id] = implode(' · ', $teks);
            }
        }

        return $out;
    }

    private static function terbuka(int $id, string $field): object
    {
        $so = SalesOrder::row($id, true);
        if ($so->status === 'batal') {
            throw ValidationException::withMessages([$field => 'Sales Order batal tidak dapat diberi catatan atau komentar.']);
        }
        if (Quotation::gratis(Quotation::row($so->id_quotation))) {
            throw ValidationException::withMessages([$field => 'Sales Order gratis tidak memakai Catatan Request Invoice.']);
        }

        return $so;
    }
}
