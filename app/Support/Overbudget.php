<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Request Over Budget: dokumen terpisah dari pengajuan (keputusan user 21-12-2026). Hanya dokumen Disetujui yang menambah budget
 * (dihitung Expenses::budgets); costing Penjualan Program tidak diubah.
 */
class Overbudget
{
    public const LOG = 'Request Over Budget';

    public static function canApprove(): bool
    {
        return (Permissions::superadmin(Auth::user()) || Expenses::role('Direktur')) && Gate::allows('menu', ['approval_overbudget', 'Approve']);
    }

    /** @param array{tipe_biaya: string, items: array<int, array{key?: ?string, item?: ?string, qty: string, harga: string, alasan: string}>} $input */
    public static function save(int $program, array $input): int
    {
        return Sales::transaction(function () use ($program, $input) {
            $p = Sales::program($program, true);
            Expenses::access($program, 'Add');
            Sales::open($p);
            $costing = collect(Expenses::budget($program, $input['tipe_biaya'])['items'])->filter(fn ($i) => $i['id_penjualan_biaya'])->keyBy('key');
            $details = [];
            $sum = BigDecimal::zero();
            foreach ($input['items'] as $i) {
                $key = (string) ($i['key'] ?? '');
                $source = $key !== '' ? $costing->get($key) : null;
                if ($key !== '' && ! $source) {
                    throw ValidationException::withMessages(['items' => 'Item tidak tersedia pada kategori program ini.']);
                }
                $name = $source['item'] ?? trim((string) ($i['item'] ?? ''));
                $alasan = trim((string) ($i['alasan'] ?? ''));
                if ($name === '') {
                    throw ValidationException::withMessages(['items' => 'Item baru wajib diberi nama.']);
                }
                if ($alasan === '' || mb_strlen($alasan) > 300) {
                    throw ValidationException::withMessages(['items' => 'Alasan wajib diisi pada setiap item (maksimal 300 karakter).']);
                }
                $total = Expenses::money(BigDecimal::of((string) $i['qty'])->multipliedBy((string) $i['harga']));
                if (BigDecimal::of($total)->isLessThanOrEqualTo(0)) {
                    throw ValidationException::withMessages(['items' => 'Total item harus positif.']);
                }
                $details[] = ['id_penjualan_biaya' => $source['id_penjualan_biaya'] ?? null, 'item' => $name, 'qty' => $i['qty'], 'harga' => $i['harga'], 'total' => $total, 'alasan' => $alasan];
                $sum = $sum->plus($total);
            }
            if ($sum->isLessThanOrEqualTo(0) || $sum->isGreaterThan('9999999999999.99')) {
                throw ValidationException::withMessages(['items' => 'Total request tidak valid.']);
            }
            // Prefix RO: nomor LMI/OB lama masih dirujuk catatan migrasi, jadi tidak boleh terbit kembar.
            $data = ['nomor' => Sales::number('pengajuan_ob', 'LMI/RO/'.now()->format('m/y')), 'id_penjualan' => $program, 'tipe_biaya' => $input['tipe_biaya'],
                'tanggal' => today()->toDateString(), 'total' => (string) $sum, 'status' => 'menunggu', 'request_by' => Auth::id(), ...Invoice::audit()];
            $id = DB::table('pengajuan_ob')->insertGetId($data);
            foreach ($details as $d) {
                DB::table('pengajuan_ob_detail')->insert(['id_ob' => $id, ...$d, ...Invoice::audit()]);
            }
            write_log(self::LOG, 'Ajukan', 'Ajukan '.$data['nomor'], ['sub_module' => 'Pengajuan', 'new' => $data, 'detail_changes' => ['Item' => ['old' => [], 'new' => $details]]], 'pengajuan_ob', $id, $data['nomor']);

            return $id;
        });
    }

    /** setujui / tolak oleh approver; batal oleh pengajunya. Semua hanya dari status menunggu. */
    public static function transition(int $id, string $action, ?string $alasan = null): void
    {
        Sales::transaction(function () use ($id, $action, $alasan) {
            $read = DB::table('pengajuan_ob')->where('id', $id)->first() ?? abort(404);
            $p = Sales::program($read->id_penjualan, true);
            if ($action === 'batal') {
                Expenses::access($read->id_penjualan, 'Add');
                abort_unless((int) $read->request_by === (int) Auth::id(), 403);
            } else {
                Gate::authorize('menu', ['approval_overbudget', 'Approve']);
                $scope = DB::table('penjualan_program as p')->where('p.id', $read->id_penjualan)->where('p.status', 'final');
                Expenses::scope($scope);
                abort_unless(self::canApprove() && $scope->exists(), 403);
                abort_unless(Expenses::mayProcessOwn((int) $read->request_by), 403, 'Tidak boleh memproses request sendiri.');
                if ($action === 'setujui') {
                    Sales::open($p);
                }
            }
            $old = DB::table('pengajuan_ob')->where('id', $id)->lockForUpdate()->first();
            if ($old->status !== 'menunggu') {
                throw ValidationException::withMessages(['overbudget' => 'Status request tidak dapat diproses ulang.']);
            }
            $new = match ($action) {
                'setujui' => ['status' => 'disetujui', 'approved_by' => Auth::id(), 'approved_date' => now()],
                'tolak' => ['status' => 'ditolak', 'approved_by' => Auth::id(), 'approved_date' => now(), 'alasan_tolak' => $alasan],
                'batal' => ['status' => 'batal', 'closed_by' => Auth::id(), 'closed_date' => now()],
            };
            DB::table('pengajuan_ob')->where('id', $id)->update($new + ['updated_by' => Auth::id(), 'updated_date' => now()]);
            $note = $action === 'setujui' ? ' (budget kategori bertambah '.Expenses::money($old->total).')' : '';
            write_log(self::LOG, ucfirst($action), ucfirst($action).' '.$old->nomor.$note,
                ['sub_module' => $action === 'batal' ? 'Pengajuan' : 'Approval', 'old' => (array) $old, 'new' => array_merge((array) $old, $new)], 'pengajuan_ob', $id, $old->nomor);
        });
    }
}
