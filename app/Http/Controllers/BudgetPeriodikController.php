<?php

namespace App\Http\Controllers;

use App\Support\BudgetPeriodik;
use App\Support\Coa;
use App\Support\PettyCash;
use App\Support\ServerDataTable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Budget Pembayaran Periodik (RE budget_periodik, BR-BP-01..10), USULAN menunggu BA. Master tidak diubah langsung: form menghasilkan pengajuan BG yang diputuskan
 * di Approval Perubahan Budget. Izin: lihat (daftar, modal), tambah (form + ajukan), ubah (Proses Budget). Beda dari Sendigs: COA GL level 5, Proses Budget yang benar.
 */
class BudgetPeriodikController extends Controller
{
    private const MENU = 'budget_periodik';

    /** Teks status satu master: Aktif, Selesai (masa berlaku habis), atau Nonaktif. */
    private function statusOf(array $m): array
    {
        $inSys = (int) ($m['in_sys'] ?? 0);
        if (! $m['aktif']) {
            return ['nonaktif', 'Nonaktif'];
        }

        return BudgetPeriodik::isActive($m, $inSys) ? ['aktif', 'Aktif'] : ['selesai', 'Selesai'];
    }

    public function index(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $ov = BudgetPeriodik::overview();
        if ($request->route('datatable')) {
            $canAdd = Gate::allows('menu', [self::MENU, 'Add']);
            $ts = fn ($t) => (int) strtotime((string) $t);
            $sorts = [1 => fn ($r) => mb_strtolower($r['name']), 2 => fn ($r) => $r['sum']['act'], 3 => fn ($r) => $r['sum']['bln'], 4 => fn ($r) => $r['sum']['thn'],
                // Status: menunggu approval dulu (pengajuan terbaru di atas), lalu yang lain menurut keputusan BG terbaru; tanpa BG paling bawah.
                5 => fn ($r) => $r['pending'] ? [0, -$ts($r['pending']['at'])] : ($r['last'] ? [1, -$ts($r['last']['decided_date'] ?: $r['last']['at'])] : [2, 0])];

            return ServerDataTable::fromArray($request, $ov['rows'], 7,
                fn ($r) => $r['name'].' '.($r['pending'] ? 'menunggu approval '.$r['pending']['no'] : 'aktif '.($r['last']['no'] ?? '')), $sorts,
                function ($r, $no) use ($canAdd) {
                    $p = $r['pending'];

                    return ['no' => $no, 'dept' => $r['dept'], 'nama' => $r['name'], 'aktif' => $r['sum']['act'], 'total_item' => $r['sum']['n'], 'bulan' => $r['sum']['bln'], 'tahun' => $r['sum']['thn'],
                        'pending_no' => $p['no'] ?? null, 'pending_count' => $p ? count($p['lines']) : 0, 'last_no' => $r['last']['no'] ?? null, 'can_edit' => $canAdd && ! $p];
                });
        }
        $dd = [];
        foreach (BudgetPeriodik::departments() as $id => $name) {
            $n = count($ov['byDept'][$id] ?? []);
            $dd[] = ['id' => (int) $id, 'name' => $name, 'sub' => isset($ov['pending'][$id]) ? 'Menunggu approval '.$ov['pending'][$id]['no'] : ($n ? 'Sudah ada '.$n.' item' : 'Belum ada budget'),
                'locked' => isset($ov['pending'][$id])];
        }

        return Inertia::render('BudgetPeriodik/Index', ['departments' => $dd, 'can' => ['add' => Gate::allows('menu', [self::MENU, 'Add']), 'proses' => Gate::allows('menu', [self::MENU, 'Manage'])],
            'tahun' => (int) now()->format('Y')]);
    }

    /** Modal Lihat: ringkasan, master, dan riwayat BG satu departemen. */
    public function show(int $dept)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $name = BudgetPeriodik::departmentName($dept);
        $masters = BudgetPeriodik::masters($dept);
        $bgs = BudgetPeriodik::bgs($dept);
        $pending = collect($bgs)->firstWhere('status', 'pending');
        $inSys = [];
        foreach ($masters as $m) {
            $inSys[$m['id']] = $m['in_sys'];
        }

        return response()->json(['dept' => $dept, 'nama' => $name, 'sum' => BudgetPeriodik::summary($masters, $inSys), 'pending' => $pending ? ['no' => $pending['no'], 'count' => count($pending['lines'])] : null,
            'can_edit' => Gate::allows('menu', [self::MENU, 'Add']) && ! $pending,
            'rows' => array_map(function ($m) {
                [$key, $label] = $this->statusOf($m);

                return ['id' => $m['id'], 'coa' => $m['coa'], 'nama' => $m['nama'], 'tipe' => $m['tipe'], 'jadwal' => BudgetPeriodik::scheduleText($m['tipe'], $m['tanggal']), 'nilai' => $m['nilai'],
                    'masa' => $m['masa_berlaku'] > 0 ? BudgetPeriodik::used($m, $m['in_sys']).' / '.$m['masa_berlaku'].' kali' : 'Selalu', 'status' => $key, 'status_label' => $label];
            }, $masters),
            'riwayat' => array_values(array_map(fn ($bg) => $this->bgView($bg), $bgs))]);
    }

    /** Bentuk BG untuk layar: baris dengan label jenis, perubahan field "sebelum → sesudah", dan keputusan. */
    public static function bgView(array $bg): array
    {
        return ['no' => $bg['no'], 'status' => $bg['status'], 'by' => $bg['by'], 'at' => $bg['at'], 'decided_date' => $bg['decided_date'], 'dept' => $bg['dept'], 'dept_name' => $bg['dept_name'],
            'lines' => array_map(fn ($l) => ['id' => $l['id'], 'kind' => $l['kind'], 'kind_label' => BudgetPeriodik::KINDS[$l['kind']][1], 'nama' => $l['after']['nama'],
                // Nama item sebelum perubahan (item baru: nama barunya), untuk kolom Item di layar keputusan.
                'item' => $l['kind'] === 'new' ? $l['after']['nama'] : ($l['before']['nama'] ?? $l['after']['nama']),
                'after' => ['coa' => $l['after']['coa'], 'tipe' => BudgetPeriodik::valueText('tipe', $l['after']['tipe']), 'jadwal' => BudgetPeriodik::scheduleText($l['after']['tipe'], $l['after']['tanggal']),
                    'nilai' => BudgetPeriodik::valueText('nilai', $l['after']['nilai']), 'masa' => BudgetPeriodik::valueText('masa_berlaku', $l['after']['masa_berlaku']), 'status' => BudgetPeriodik::valueText('aktif', $l['after']['aktif'])],
                'changes' => array_map(fn ($f) => ['field' => $f, 'label' => BudgetPeriodik::LABELS[$f], 'before' => BudgetPeriodik::valueText($f, $l['before'][$f] ?? null), 'after' => BudgetPeriodik::valueText($f, $l['after'][$f])], $l['fields']),
                'decision' => $l['decision'], 'note' => $l['note'], 'decided_date' => $l['decided_date']], $bg['lines'])];
    }

    /** Form item satu departemen (BR-BP-05): state baris master + usulan, terkunci bila ada BG pending. */
    public function edit(int $dept)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $name = BudgetPeriodik::departmentName($dept);
        $masters = BudgetPeriodik::masters($dept);
        $coaNames = [];
        try {
            $coaNames = PettyCash::coaNames(array_column($masters, 'coa'));
        } catch (\Illuminate\Validation\ValidationException) {
            // GL tidak terjangkau: kode COA saja yang tampil.
        }
        $pending = collect(BudgetPeriodik::bgs($dept, 'pending'))->first();

        return Inertia::render('BudgetPeriodik/Form', ['dept' => $dept, 'deptName' => $name, 'nextBg' => BudgetPeriodik::previewNo(),
            'pending' => $pending ? ['no' => $pending['no'], 'count' => count($pending['lines'])] : null,
            'rows' => array_map(function ($m) use ($coaNames) {
                [$key, $label] = $this->statusOf($m);

                return ['id' => $m['id'], 'coa' => $m['coa'], 'coa_label' => isset($coaNames[$m['coa']]) ? $m['coa'].' - '.$coaNames[$m['coa']] : $m['coa'], 'nama' => $m['nama'], 'tipe' => $m['tipe'],
                    'tanggal' => $m['tanggal'], 'nilai' => (string) (int) round($m['nilai']), 'masa_berlaku' => $m['masa_berlaku'], 'masa_awal' => $m['masa_awal'], 'aktif' => $m['aktif'],
                    'used' => BudgetPeriodik::used($m, $m['in_sys']), 'status' => $key, 'status_label' => $label, 'rej' => $m['rej']];
            }, $masters)]);
    }

    public function store(Request $request, int $dept)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        // Form tanpa baris tidak mengirim `rows`: diperlakukan sebagai daftar kosong (pesan "Isi minimal satu item"); bukan array = tidak valid.
        $rows = $request->input('rows', []);
        $bg = BudgetPeriodik::createBg($dept, is_array($rows) ? array_values($rows) : [['__invalid' => 1], 'x']);

        return redirect('/budget-periodik')->with('success', 'Perubahan '.$bg->no_bg.' diajukan ('.$bg->count.' perubahan) dan menunggu Approval Perubahan Budget.');
    }

    public function proses(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $r = BudgetPeriodik::prosesBudget();

        return back()->with('success', 'Budget periodik tahun '.$r['tahun'].' diproses: '.$r['item'].' item ke '.$r['coa'].' COA.');
    }

    /** Daftar COA level 5 untuk pilihan Post Pengeluaran di form. */
    public function coa(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $q = trim((string) ($request->validate(['q' => 'nullable|string|max:100'])['q'] ?? ''));
        try {
            return response()->json(['data' => Coa::search($q)]);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => PettyCash::COA_DOWN, 'data' => []]);
        }
    }
}
