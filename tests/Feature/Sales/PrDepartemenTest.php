<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\PrDepartemen;
use App\Support\PrDepartemenPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Master\MasterTestCase;

/**
 * PR Departemen (fr-nfr-pr-departemen.md PRD-FR-01 – PRD-FR-18). Perilaku bisnis mengikuti RE modul non_rutin Sendigs; kasus yang di Sendigs
 * lolos lewat pemanggilan langsung (Management tanpa Finance, item PR lain, edit setelah disetujui, Close tanpa izin, nomor melebihi batas,
 * COA di luar daftar) di sini diuji sebagai penolakan.
 */
class PrDepartemenTest extends MasterTestCase
{
    private int $dept1;

    private int $dept2;

    private int $unit;

    private int $coa;

    private int $coaOther;

    private User $root;

    private User $staf;

    private User $staf2;

    private User $finance;

    private User $mgmt;

    private User $closer;

    private string $docRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 6)->startOfDay());
        $this->docRoot = storage_path('framework/testing-prd-'.getmypid());
        config(['labmania.document_root' => $this->docRoot]);
        (require base_path('database/migrations/2026_12_06_090000_pr_departemen.php'))->up();
        (require base_path('database/migrations/2026_12_23_090000_metode_pembelian.php'))->up();
        (require base_path('database/migrations/2026_12_24_090000_kasbon_pr.php'))->up();
        (require base_path('database/migrations/2026_12_11_090000_coa_expense.php'))->up();
        (require base_path('database/migrations/2026_12_11_100000_pensiun_pr_departemen_coa.php'))->up();
        (require base_path('database/migrations/2026_12_17_120000_departemen_divisi_deskripsi.php'))->up();
        $this->dept1 = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-001', 'nama' => 'Produksi', 'aktif' => 1]);
        $this->dept2 = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-002', 'nama' => 'Maintenance', 'aktif' => 1]);
        $this->unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'Pcs', 'deleted' => 'N']);
        DB::table('ms_satuan')->insert(['category' => 'unit', 'code' => 'lama', 'nama' => 'Lama', 'deleted' => 'Y']);
        DB::table('ms_satuan')->insert(['category' => 'rate_fixed', 'code' => 'event', 'nama' => 'Event', 'deleted' => 'N']);
        $this->coa = DB::table('coa_master')->insertGetId(['no_perkiraan' => '6101-01-01', 'nama' => 'Biaya ATK', 'level' => '5']);
        $this->coaOther = DB::table('coa_master')->insertGetId(['no_perkiraan' => '6102-01-01', 'nama' => 'Biaya Lain', 'level' => '5']);
        DB::table('coa_expense')->insert(['jenis_pengeluaran' => 'PR Department', 'keterangan' => 'COA PR Departemen', 'coa' => '6101-01-01']);
        $this->root = $this->admin();
        $this->staf = $this->account('staf_pr', ['department_id' => (string) $this->dept1]);
        $this->staf2 = $this->account('staf_dua');
        $this->finance = $this->account('finance_pr');
        $this->mgmt = $this->account('mgmt_pr');
        $this->closer = $this->account('closer_pr');
        foreach ([$this->staf, $this->staf2] as $u) {
            $this->grant($u, 'pr_departemen', 'lihat', 'tambah', 'ubah');
        }
        $this->grant($this->finance, 'approval_pr_dept_finance', 'lihat', 'approve');
        $this->grant($this->mgmt, 'approval_pr_dept_management', 'lihat', 'approve');
        $this->grant($this->closer, 'pr_departemen', 'lihat', 'hapus');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->docRoot);
        parent::tearDown();
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    private function item(array $over = []): array
    {
        return $over + ['nm_barang' => 'Kertas A4', 'spec' => '80 gsm', 'qty' => '10', 'id_satuan' => $this->unit, 'id_coa' => $this->coa, 'harga' => '50,000',
            'tanggal' => '2026-12-20', 'keterangan' => 'Untuk kantor'];
    }

    private function payload(array $over = []): array
    {
        return $over + ['id_departemen' => $this->dept1, 'project_name' => 'Pembelian ATK', 'tingkat_pr' => 'normal', 'items' => [$this->item()]];
    }

    private function make(User $by, array $over = []): object
    {
        $this->login($by)->post('/pr-departemen', $this->payload($over))->assertSessionHasNoErrors()->assertRedirect('/pr-departemen');

        return DB::table('pr_departemen')->orderByDesc('id')->first();
    }

    private function decide(User $by, object $pr, string $tahap, string $aksi, array $extra = [])
    {
        return $this->login($by)->post("/pr-departemen/{$pr->id}/{$tahap}/{$aksi}", $extra);
    }

    private function approved(User $creator, array $over = []): object
    {
        $pr = $this->make($creator, $over);
        $this->decide($this->finance, $pr, 'finance', 'setuju')->assertSessionHasNoErrors();
        $this->decide($this->mgmt, $pr, 'management', 'setuju')->assertSessionHasNoErrors();

        return DB::table('pr_departemen')->where('id', $pr->id)->first();
    }

    private function ids(User $by, string $url): array
    {
        return array_map('intval', array_column($this->login($by)->getJson($url.'?draw=1&start=0&length=25')->assertOk()->json('data'), 'id'));
    }

    private function row(array $over = []): object
    {
        return (object) ($over + ['closed_date' => null, 'tolak_management_by' => null, 'tolak_finance_by' => null, 'app_management_by' => null, 'app_finance_by' => null,
            'alasan_tolak_finance' => null, 'alasan_tolak_management' => null]);
    }

    public function test_migration_registers_menus_and_tables_without_granting_access(): void
    {
        $this->assertFalse(Schema::hasTable('pr_departemen_coa'), 'digantikan Master COA Expense');
        $this->assertSame(0, DB::table('ms_menu')->where('kode', 'pr_departemen_coa')->count());
        foreach (['ms_departemen', 'pr_departemen', 'pr_departemen_detail', 'pr_departemen_lampiran'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        $parent = DB::table('ms_menu')->where('kode', 'm_procurement')->value('id');
        $this->assertNotNull($parent);
        $this->assertSame((int) $parent, (int) DB::table('ms_menu')->where('kode', 'pr_departemen')->value('parent_id'));
        $actions = fn (string $kode) => DB::table('ms_menu_aksi')->where('id_menu', DB::table('ms_menu')->where('kode', $kode)->value('id'))->orderBy('aksi')->pluck('aksi')->all();
        $this->assertSame(['hapus', 'lihat', 'tambah', 'ubah'], $actions('pr_departemen'));
        $this->assertSame(['approve', 'lihat'], $actions('approval_pr_dept_finance'));
        $this->assertSame(['approve', 'lihat'], $actions('approval_pr_dept_management'));
        $this->assertSame(0, DB::table('ms_group_akses')->count(), 'Migration tidak memberi hak role');
        (require base_path('database/migrations/2026_12_06_090000_pr_departemen.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'pr_departemen')->count(), 'Migration idempoten');
    }

    public function test_status_progress_and_editability_follow_columns(): void
    {
        $waiting = $this->row();
        $this->assertSame('menunggu_finance', PrDepartemen::status($waiting));
        $p = PrDepartemen::progress($waiting);
        $this->assertSame([1, 'active', 'Menunggu Approval — Finance', 'Belum masuk ke tahap Direktur'], [$p['stage'], $p['state'], $p['text'], $p['meta']]);
        $this->assertSame(['active', 'pending', 'pending'], array_column($p['stages'], 'state'));
        $this->assertSame(['PR — Finance', 'PR — Direktur', 'Metode Pembelian'], array_column($p['stages'], 'name'));

        $finance = $this->row(['app_finance_by' => 5]);
        $p = PrDepartemen::progress($finance);
        $this->assertSame('menunggu_management', PrDepartemen::status($finance));
        $this->assertSame([2, 'Menunggu Approval — Direktur', 'Disetujui Finance · Menunggu Direktur'], [$p['stage'], $p['text'], $p['meta']]);
        $this->assertSame(['done', 'active', 'pending'], array_column($p['stages'], 'state'));

        $done = $this->row(['app_finance_by' => 5, 'app_management_by' => 6]);
        $p = PrDepartemen::progress($done);
        $this->assertSame('disetujui', PrDepartemen::status($done));
        $this->assertSame([3, 'Menentukan Metode Pembelian'], [$p['stage'], $p['text']]);
        $this->assertSame(['done', 'done', 'active'], array_column($p['stages'], 'state'));

        $rejected = $this->row(['tolak_finance_by' => 5, 'alasan_tolak_finance' => '   ']);
        $p = PrDepartemen::progress($rejected);
        $this->assertSame(['reject', 'Ditolak — Finance', 'Pengajuan ditolak'], [$p['state'], $p['text'], $p['reason']]);

        $management = $this->row(['app_finance_by' => 5, 'tolak_management_by' => 6, 'alasan_tolak_finance' => 'dari finance']);
        $p = PrDepartemen::progress($management);
        $this->assertSame(['reject', 'Ditolak — Direktur', 'dari finance'], [$p['state'], $p['text'], $p['reason']], 'Alasan jatuh ke alasan Finance bila Management tidak mengisi');
        $this->assertSame(['done', 'reject', 'pending'], array_column($p['stages'], 'state'));

        $closed = $this->row(['app_finance_by' => 5, 'app_management_by' => 6, 'closed_date' => '2026-12-06']);
        $this->assertSame('ditutup', PrDepartemen::status($closed));
        $this->assertSame(3, PrDepartemen::progress($closed)['stage'], 'Progress tidak mengenal Close');
        foreach ([[$waiting, true], [$finance, true], [$rejected, true], [$done, false], [$closed, false]] as [$r, $editable]) {
            $this->assertSame($editable, PrDepartemen::editable($r));
        }
    }

    public function test_item_validation_returns_the_first_failing_message_in_order(): void
    {
        $cases = [
            [[], 'Item barang harus diisi minimal 1 item sebelum menyimpan.'],
            [[$this->item(), $this->item(['nm_barang' => ' '])], 'Nama Barang/Jasa pada item ke-2 harus diisi.'],
            [[$this->item(['id_coa' => 0])], 'COA pada item ke-1 wajib dipilih.'],
            [[$this->item(['id_coa' => $this->coaOther])], 'COA pada item ke-1 tidak termasuk COA PR Department di Master COA.'],
            [[$this->item(['qty' => '0'])], 'Qty pada item ke-1 harus diisi dan lebih dari 0.'],
            [[$this->item(['qty' => 'abc'])], 'Qty pada item ke-1 harus diisi dan lebih dari 0.'],
            [[$this->item(['harga' => '0'])], 'Est Harga pada item ke-1 harus diisi dan lebih dari 0.'],
            [[$this->item(['id_satuan' => 0])], 'Satuan pada item ke-1 wajib dipilih.'],
            [[$this->item(['id_satuan' => DB::table('ms_satuan')->where('code', 'lama')->value('id')])], 'Satuan pada item ke-1 wajib dipilih.'],
            [[$this->item(['id_satuan' => DB::table('ms_satuan')->where('code', 'event')->value('id')])], 'Satuan pada item ke-1 wajib dipilih.'],
            [[$this->item(['tanggal' => '2026-13-45'])], 'Tanggal dibutuhkan pada item ke-1 wajib diisi.'],
            [[$this->item(['spec' => str_repeat('x', 101)])], 'Spesifikasi pada item ke-1 maksimal 100 karakter.'],
        ];
        foreach ($cases as [$items, $message]) {
            try {
                PrDepartemen::items($items);
                $this->fail('Harus ditolak: '.$message);
            } catch (ValidationException $e) {
                $this->assertSame($message, $e->errors()['items'][0]);
            }
        }
        $ok = PrDepartemen::items([$this->item(['qty' => '1,250.5', 'harga' => '1,000'])]);
        $this->assertSame(['1250.50', '1000.00'], [(string) $ok[0]['qty'], (string) $ok[0]['harga']], 'Koma ribuan dibuang');
    }

    public function test_create_issues_pln_number_computes_totals_on_the_server_and_logs(): void
    {
        $first = $this->make($this->staf, ['items' => [$this->item(), $this->item(['nm_barang' => 'Pulpen', 'qty' => '2.5', 'harga' => '1,000'])]]);
        $this->assertSame('PLN2612001', $first->no_pengajuan);
        $this->assertNull($first->no_pr);
        $this->assertEqualsWithDelta(12.5, (float) $first->qty, 0.001);
        $this->assertEqualsWithDelta(502500, (float) $first->harga, 0.001, 'harga header = Σ(harga satuan × qty)');
        $this->assertSame('PLN2612002', $this->make($this->staf)->no_pengajuan);
        $this->assertSame(['Kertas A4', 'Pulpen'], DB::table('pr_departemen_detail')->where('id_pr_departemen', $first->id)->orderBy('id')->pluck('nm_barang')->all(), 'Teks disimpan apa adanya');
        $this->assertSame(PrDepartemen::status($first), 'menunggu_finance');
        $log = DB::table('logs')->where('module', 'PR Departemen')->where('action', 'Tambah')->first();
        $this->assertSame('PLN2612001', DB::table('logs')->where('module', 'PR Departemen')->where('action', 'Tambah')->orderBy('id')->value('ref_no'));
        $this->assertNotNull($log->created_by);
        $this->travelTo(now()->setDate(2027, 1, 5)->startOfDay());
        $this->assertSame('PLN2701001', $this->make($this->staf)->no_pengajuan, 'Nomor reset tiap bulan');
    }

    public function test_pln_number_over_capacity_is_rejected_instead_of_truncated(): void
    {
        DB::table('pr_departemen')->insert(['no_pengajuan' => 'PLN2612999', 'id_departemen' => $this->dept1, 'project_name' => 'Penuh', 'qty' => 1, 'harga' => 1]);
        $this->login($this->staf)->post('/pr-departemen', $this->payload())->assertSessionHasErrors('nomor');
        $this->assertSame(1, DB::table('pr_departemen')->count());
    }

    public function test_department_is_locked_for_non_superadmin_only_when_it_is_found(): void
    {
        $this->assertSame($this->dept1, (int) $this->make($this->staf, ['id_departemen' => $this->dept2])->id_departemen, 'Departemen user dipaksa');
        $this->assertSame($this->dept2, (int) $this->make($this->staf2, ['id_departemen' => $this->dept2])->id_departemen, 'Tanpa departemen user, isian form dipakai');
        $this->assertSame($this->dept2, (int) $this->make($this->root, ['id_departemen' => $this->dept2])->id_departemen, 'Superadmin bebas memilih');
        DB::table('users')->where('id_user', $this->staf->id_user)->update(['department_id' => '999']);
        $this->assertSame($this->dept2, (int) $this->make($this->staf, ['id_departemen' => $this->dept2])->id_departemen, 'Departemen user tidak ditemukan di master');
    }

    public function test_finance_then_management_flow_issues_pr_number_and_keeps_original_values(): void
    {
        $pr = $this->make($this->staf);
        $detail = (int) DB::table('pr_departemen_detail')->where('id_pr_departemen', $pr->id)->value('id');
        $this->assertContains($pr->id, $this->ids($this->finance, '/pr-departemen/approval/finance/data'));
        $this->assertNotContains($pr->id, $this->ids($this->mgmt, '/pr-departemen/approval/management/data'));

        $this->decide($this->finance, $pr, 'finance', 'setuju', ['items' => [['id' => $detail, 'qty' => '8', 'harga' => '45,000']], 'catatan' => 'Sesuai'])
            ->assertSessionHasNoErrors()->assertRedirect('/pr-departemen/approval/finance');
        $row = DB::table('pr_departemen')->where('id', $pr->id)->first();
        $this->assertSame('menunggu_management', PrDepartemen::status($row));
        $this->assertSame('Sesuai', $row->catatan_finance);
        $this->assertEqualsWithDelta(360000, (float) $row->harga_rev, 0.001);
        $this->assertEqualsWithDelta(8, (float) $row->qty_rev, 0.001);
        $this->assertEqualsWithDelta(10, (float) DB::table('pr_departemen_detail')->where('id', $detail)->value('qty'), 0.001, 'Nilai asli tidak berubah');
        $this->assertNotContains($pr->id, $this->ids($this->finance, '/pr-departemen/approval/finance/data'));
        $this->assertContains($pr->id, $this->ids($this->mgmt, '/pr-departemen/approval/management/data'));

        $this->decide($this->mgmt, $pr, 'management', 'setuju')->assertSessionHasNoErrors();
        $row = DB::table('pr_departemen')->where('id', $pr->id)->first();
        $this->assertSame('PRN26120001', $row->no_pr);
        $this->assertSame('disetujui', PrDepartemen::status($row));
        $this->assertNotContains($pr->id, $this->ids($this->mgmt, '/pr-departemen/approval/management/data'));
        $second = $this->approved($this->staf);
        $this->assertSame('PRN26120002', $second->no_pr);
        $this->travelTo(now()->setDate(2027, 1, 5)->startOfDay());
        $this->assertSame('PRN27010001', $this->approved($this->staf)->no_pr, 'Nomor PR reset tiap bulan');
        $this->assertSame(6, DB::table('logs')->where('module', 'PR Departemen')->where('action', 'Approve')->count(), 'Tiap approval (Finance dan Management, tiga PR) tercatat');
    }

    public function test_rejection_without_reason_then_edit_returns_the_pr_to_the_finance_queue(): void
    {
        $pr = $this->make($this->staf);
        $this->decide($this->finance, $pr, 'finance', 'tolak')->assertSessionHasNoErrors();
        $row = DB::table('pr_departemen')->where('id', $pr->id)->first();
        $this->assertSame('ditolak_finance', PrDepartemen::status($row));
        $this->assertNull($row->alasan_tolak_finance, 'Alasan tolak tidak diwajibkan');
        $this->assertNotContains($pr->id, $this->ids($this->finance, '/pr-departemen/approval/finance/data'));

        $this->login($this->staf)->post('/pr-departemen/'.$pr->id, $this->payload(['project_name' => 'Revisi']))->assertSessionHasNoErrors();
        $row = DB::table('pr_departemen')->where('id', $pr->id)->first();
        $this->assertSame(['menunggu_finance', 'Revisi'], [PrDepartemen::status($row), $row->project_name]);
        $this->assertNull($row->tolak_finance_by);
        $this->assertContains($pr->id, $this->ids($this->finance, '/pr-departemen/approval/finance/data'), 'PR ditolak yang diedit kembali ke antrean Finance');

        $detail = (int) DB::table('pr_departemen_detail')->where('id_pr_departemen', $pr->id)->value('id');
        $this->decide($this->finance, $pr, 'finance', 'setuju', ['items' => [['id' => $detail, 'qty' => '5', 'harga' => '1000']]])->assertSessionHasNoErrors();
        $this->decide($this->mgmt, $pr, 'management', 'tolak', ['alasan' => 'Anggaran habis'])->assertSessionHasNoErrors();
        $row = DB::table('pr_departemen')->where('id', $pr->id)->first();
        $this->assertSame(['ditolak_management', 'Anggaran habis'], [PrDepartemen::status($row), $row->alasan_tolak_management]);
        $this->assertNull($row->no_pr, 'Penolakan Management tidak menerbitkan nomor PR');
        $this->assertNotNull($row->app_finance_by, 'Persetujuan Finance tidak dihapus oleh penolakan Management');

        $this->login($this->staf)->post('/pr-departemen/'.$pr->id, $this->payload())->assertSessionHasNoErrors();
        $row = DB::table('pr_departemen')->where('id', $pr->id)->first();
        $this->assertSame('menunggu_finance', PrDepartemen::status($row));
        $this->assertNull($row->qty_rev);
    }

    public function test_management_may_not_process_own_pr_but_finance_and_superadmin_may(): void
    {
        $this->grant($this->mgmt, 'pr_departemen', 'lihat', 'tambah');
        $own = $this->make($this->mgmt);
        $this->decide($this->finance, $own, 'finance', 'setuju')->assertSessionHasNoErrors();
        $this->decide($this->mgmt, $own, 'management', 'setuju')->assertSessionHasErrors('pembuat');
        $this->decide($this->mgmt, $own, 'management', 'tolak')->assertSessionHasErrors('pembuat');
        $this->assertNull(DB::table('pr_departemen')->where('id', $own->id)->value('no_pr'));

        $this->grant($this->finance, 'pr_departemen', 'lihat', 'tambah');
        $mine = $this->make($this->finance);
        $this->decide($this->finance, $mine, 'finance', 'setuju')->assertSessionHasNoErrors();
        $this->assertSame('menunggu_management', PrDepartemen::status(DB::table('pr_departemen')->where('id', $mine->id)->first()), 'Finance boleh memproses PR miliknya');

        $rootPr = $this->make($this->root);
        $this->decide($this->finance, $rootPr, 'finance', 'setuju')->assertSessionHasNoErrors();
        $this->decide($this->root, $rootPr, 'management', 'setuju')->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('pr_departemen')->where('id', $rootPr->id)->value('no_pr'), 'Superadmin dikecualikan');
    }

    public function test_server_rejects_what_sendigs_accepted_through_direct_calls(): void
    {
        $pr = $this->make($this->staf);
        $this->decide($this->mgmt, $pr, 'management', 'setuju')->assertSessionHasErrors('status');
        $this->assertNull(DB::table('pr_departemen')->where('id', $pr->id)->value('no_pr'), 'Management tidak dapat melewati Finance');

        $other = $this->make($this->staf2);
        $foreign = (int) DB::table('pr_departemen_detail')->where('id_pr_departemen', $other->id)->value('id');
        $this->decide($this->finance, $pr, 'finance', 'setuju', ['items' => [['id' => $foreign, 'qty' => '1', 'harga' => '1']]])->assertSessionHasErrors('items');
        $this->assertSame('menunggu_finance', PrDepartemen::status(DB::table('pr_departemen')->where('id', $pr->id)->first()));
        $this->assertNull(DB::table('pr_departemen_detail')->where('id', $foreign)->value('qty_rev'), 'Item PR lain tidak tersentuh');

        $this->decide($this->staf, $pr, 'finance', 'setuju')->assertForbidden();
        $this->decide($this->finance, $pr, 'management', 'setuju')->assertForbidden();

        $done = $this->approved($this->staf);
        $this->login($this->staf)->post('/pr-departemen/'.$done->id, $this->payload(['project_name' => 'Diubah']))->assertSessionHasErrors('status');
        $this->assertSame('Pembelian ATK', DB::table('pr_departemen')->where('id', $done->id)->value('project_name'));
        $this->login($this->staf)->get('/pr-departemen/'.$done->id.'/edit')->assertStatus(422);
        $this->login($this->staf2)->post('/pr-departemen/'.$pr->id, $this->payload())->assertForbidden();

        $this->login($this->staf)->post('/pr-departemen/'.$pr->id.'/close', ['alasan' => 'x'])->assertForbidden();
        $this->assertNull(DB::table('pr_departemen')->where('id', $pr->id)->value('closed_date'));

        $this->login($this->staf)->post('/pr-departemen', $this->payload(['items' => [$this->item(['id_coa' => $this->coaOther])]]))->assertSessionHasErrors('items');
    }

    public function test_list_scopes_to_the_creator_and_orders_urgent_then_status_then_newest(): void
    {
        $a = $this->make($this->staf);
        $urgent = $this->make($this->staf, ['tingkat_pr' => 'urgent']);
        $rejected = $this->make($this->staf);
        $this->decide($this->finance, $rejected, 'finance', 'tolak');
        $approved = $this->approved($this->staf);
        $theirs = $this->make($this->staf2);

        $this->assertSame([$urgent->id, $a->id, $rejected->id, $approved->id], $this->ids($this->staf, '/pr-departemen/data'), 'Urgent, menunggu, ditolak, disetujui; milik sendiri saja');
        $this->assertSame([$theirs->id], $this->ids($this->staf2, '/pr-departemen/data'));
        $this->assertEqualsCanonicalizing([$a->id, $urgent->id, $rejected->id, $approved->id, $theirs->id], $this->ids($this->root, '/pr-departemen/data'));
        $this->login($this->staf)->getJson('/pr-departemen/data?draw=1&start=0&length=25&search[value]=PLN2612001')->assertOk()->assertJsonPath('data.0.id', $a->id)->assertJsonCount(1, 'data');
        $this->login($this->finance)->getJson('/pr-departemen/data?draw=1&start=0&length=25')->assertForbidden();
        $row = collect($this->login($this->staf)->getJson('/pr-departemen/data?draw=1&start=0&length=25')->json('data'))->firstWhere('id', $rejected->id);
        $this->assertSame(['reject', 'Ditolak — Finance'], [$row['progress']['state'], $row['progress']['text']]);
        $this->assertTrue($row['can_edit']);
    }

    public function test_close_requires_reason_records_actor_and_hides_the_pr(): void
    {
        $pr = $this->make($this->staf);
        $this->login($this->closer)->post('/pr-departemen/'.$pr->id.'/close', ['alasan' => ' '])->assertSessionHasErrors('alasan');
        $this->login($this->closer)->post('/pr-departemen/'.$pr->id.'/close', ['alasan' => 'Tidak dibutuhkan'])->assertSessionHasNoErrors();
        $row = DB::table('pr_departemen')->where('id', $pr->id)->first();
        $this->assertSame([$this->closer->id_user, 'Tidak dibutuhkan', 'ditutup'], [(int) $row->closed_by, $row->alasan_close, PrDepartemen::status($row)]);
        $this->assertNotContains($pr->id, $this->ids($this->staf, '/pr-departemen/data'));
        $this->assertNotContains($pr->id, $this->ids($this->finance, '/pr-departemen/approval/finance/data'));
        $this->login($this->closer)->post('/pr-departemen/'.$pr->id.'/close', ['alasan' => 'Lagi'])->assertSessionHasErrors('status');
        $this->assertSame(1, DB::table('logs')->where('module', 'PR Departemen')->where('action', 'Close')->count());
    }

    private function pdf(string $name = 'a.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    public function test_attachments_are_private_checked_and_cleaned_up(): void
    {
        $this->login($this->staf)->post('/pr-departemen', $this->payload(['lampiran' => [$this->pdf(), UploadedFile::fake()->createWithContent('x.exe', 'MZ')]]))->assertSessionHasErrors('file');
        $this->assertSame(0, DB::table('pr_departemen')->count(), 'Satu berkas gagal membatalkan seluruh simpan');
        $this->assertSame([], glob($this->docRoot.'/uploads/pr_departemen/*') ?: [], 'Berkas yang sudah terunggah tidak tertinggal');

        $pr = $this->make($this->staf, ['lampiran' => [$this->pdf('satu.pdf'), $this->pdf('dua.pdf')]]);
        $files = DB::table('pr_departemen_lampiran')->where('id_pr_departemen', $pr->id)->orderBy('id')->get();
        $this->assertSame(['satu.pdf', 'dua.pdf'], $files->pluck('nama_file')->all());
        $this->assertCount(2, glob($this->docRoot.'/uploads/pr_departemen/*'));

        $this->login($this->staf)->get('/documents/pr_departemen/'.$files[0]->id)->assertOk();
        $this->login($this->staf2)->get('/documents/pr_departemen/'.$files[0]->id)->assertForbidden();
        $this->login($this->finance)->get('/documents/pr_departemen/'.$files[0]->id)->assertOk();
        $this->login($this->mgmt)->get('/documents/pr_departemen/'.$files[0]->id)->assertOk();

        $this->login($this->staf)->post('/pr-departemen/'.$pr->id, $this->payload(['keep_lampiran' => [$files[1]->id]]))->assertSessionHasNoErrors();
        $this->assertSame(['dua.pdf'], DB::table('pr_departemen_lampiran')->where('id_pr_departemen', $pr->id)->pluck('nama_file')->all());
        $this->assertCount(1, glob($this->docRoot.'/uploads/pr_departemen/*'), 'Berkas yang dilepas dihapus');
    }

    public function test_print_contains_the_required_fields_and_renders_a_pdf(): void
    {
        $pr = $this->make($this->staf, ['items' => [$this->item(), $this->item(['nm_barang' => 'Pulpen', 'qty' => '2', 'harga' => '1,500', 'tanggal' => '2026-12-22'])]]);
        $data = PrDepartemenPdf::data($pr);
        $this->assertSame(['PR DEPARTEMEN', 'PLN2612001', 'Normal', 'Produksi'], [$data['judul'], $data['nomor'], $data['tingkat'], $data['departemen']]);
        $this->assertSame(['KERTAS A4', 'UNTUK KANTOR', 'PCS', '6101-01-01 - Biaya ATK', '10.00', '500,000', '20-Dec-2026'],
            [$data['rows'][0]['nama'], $data['rows'][0]['keterangan'], $data['rows'][0]['satuan'], $data['rows'][0]['coa'], $data['rows'][0]['qty'], $data['rows'][0]['total'], $data['rows'][0]['tanggal']]);
        $this->assertSame('503,000', $data['total']);
        $response = $this->login($this->staf)->get('/pr-departemen/'.$pr->id.'/print')->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame(1, DB::table('logs')->where('module', 'PR Departemen')->where('action', 'Cetak')->count());
        $this->login($this->staf2)->get('/pr-departemen/'.$pr->id.'/print')->assertForbidden();
        $this->assertSame('PRN26120001', PrDepartemenPdf::data($this->approved($this->staf))['nomor'], 'Cetak memakai nomor PR bila ada');
    }

    public function test_pages_render_with_the_props_the_vue_pages_depend_on(): void
    {
        $pr = $this->make($this->staf, ['lampiran' => [$this->pdf()]]);
        $this->login($this->staf)->get('/pr-departemen')->assertOk()->assertInertia(fn (Assert $p) => $p->component('PrDepartemen/Index')->where('canAdd', true));
        $this->login($this->finance)->get('/pr-departemen')->assertForbidden();
        $this->login($this->staf)->get('/pr-departemen/create')->assertOk()->assertInertia(fn (Assert $p) => $p->component('PrDepartemen/Form')->where('pr', null)
            ->where('lockedDepartemen', $this->dept1)->has('departemen', 2)->has('satuan', 1)->where('coa.0.label', '6101-01-01 - Biaya ATK')->where('items', []));
        $this->login($this->root)->get('/pr-departemen/create')->assertOk()->assertInertia(fn (Assert $p) => $p->where('lockedDepartemen', null));
        $this->login($this->staf)->get('/pr-departemen/'.$pr->id.'/edit')->assertOk()->assertInertia(fn (Assert $p) => $p->component('PrDepartemen/Form')
            ->where('pr.no_pengajuan', 'PLN2612001')->has('items', 1)->has('lampiran', 1));
        $this->login($this->finance)->get('/pr-departemen/'.$pr->id.'/edit')->assertForbidden();

        $this->login($this->finance)->get('/pr-departemen/'.$pr->id)->assertOk()->assertInertia(fn (Assert $p) => $p->component('PrDepartemen/Show')->where('status', 'menunggu_finance')
            ->where('can.finance', true)->where('can.management', false)->where('can.edit', false)->where('items.0.coa', '6101-01-01 - Biaya ATK')->where('progress.text', 'Menunggu Approval — Finance'));
        $this->login($this->staf)->get('/pr-departemen/'.$pr->id)->assertOk()->assertInertia(fn (Assert $p) => $p->where('can.edit', true)->where('can.finance', false)->where('can.close', false));
        $this->login($this->staf2)->get('/pr-departemen/'.$pr->id)->assertForbidden();
        $this->login($this->closer)->get('/pr-departemen/'.$pr->id)->assertForbidden();

        $this->decide($this->finance, $pr, 'finance', 'setuju');
        $this->login($this->mgmt)->get('/pr-departemen/'.$pr->id)->assertInertia(fn (Assert $p) => $p->where('status', 'menunggu_management')->where('can.management', true));
        $this->login($this->finance)->get('/pr-departemen/approval/finance')->assertOk()->assertInertia(fn (Assert $p) => $p->component('PrDepartemen/Antrean')->where('tahap', 'finance')->where('canApprove', true));
        $this->login($this->finance)->get('/pr-departemen/approval/management')->assertForbidden();
        $this->login($this->mgmt)->get('/pr-departemen/approval/management')->assertOk()->assertInertia(fn (Assert $p) => $p->where('tahap', 'management'));
        $this->login($this->mgmt)->get('/pr-departemen/approval/lainnya')->assertNotFound();

        $admin = $this->account('pengatur_halaman');
        $this->login($admin)->get('/pengaturan/coa-pr-departemen')->assertNotFound();
        $this->login($admin)->get('/master/departemen')->assertForbidden();
        $this->login($this->root)->get('/master/departemen')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Master/Departemen'));
    }

    public function test_coa_item_berasal_dari_master_coa_expense_dan_departemen_master_permission_gated(): void
    {
        $this->assertSame([['id' => $this->coa, 'label' => '6101-01-01 - Biaya ATK']], PrDepartemen::coa());
        DB::table('coa_expense')->where('jenis_pengeluaran', 'PR Department')->update(['coa' => '6101-01-01;6102-01-01']);
        $this->assertSame([$this->coa, $this->coaOther], array_column(PrDepartemen::coa(), 'id'));
        $this->login($this->staf)->post('/pr-departemen', $this->payload(['items' => [$this->item(['id_coa' => $this->coaOther])]]))->assertSessionHasNoErrors();
        DB::table('coa_expense')->delete();
        $this->assertSame([], PrDepartemen::coa());
        $this->login($this->staf)->post('/pr-departemen', $this->payload())->assertSessionHasErrors('items');

        $this->login($this->staf)->postJson('/master/departemen', ['nama' => 'Gudang'])->assertForbidden();
        $this->login($this->root)->post('/master/departemen', ['nama' => 'Gudang'])->assertSessionHasNoErrors();
        $this->assertSame('DP-003', DB::table('ms_departemen')->where('nama', 'Gudang')->value('kode'));
    }
}
