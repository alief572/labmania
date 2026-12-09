<?php

namespace Tests\Feature\Sales;

use App\Support\Expenses;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approval Request Payment (fr-nfr-request-payment.md RP-FR-07 – RP-FR-10, RP-FR-15): keputusan per pengajuan dalam satu simpan.
 * Setuju menandai Pengajuan Biaya Paid; Tolak membuka kunci dan masuk riwayat penolakan. Perilaku mengikuti RE `approval_request_payment` (`save_decision`).
 */
class ApprovalRequestPaymentTest extends RequestPaymentTestCase
{
    /** @return array{0:object,1:list<object>} batch dan detail-nya */
    private function batch(array $ids, array $itemOver = []): array
    {
        $this->submit(array_map(fn ($id) => $this->item($id) + $itemOver, $ids))->assertSessionHasNoErrors();
        $batch = DB::table('rp_pengajuan')->orderByDesc('id')->first();

        return [$batch, DB::table('rp_pengajuan_detail')->where('id_rp_pengajuan', $batch->id)->orderBy('id')->get()->all()];
    }

    private function verdict(array $details, string $verdict = 'setuju', string $reason = ''): array
    {
        return array_combine(array_map(fn ($d) => $d->id, $details), array_map(fn () => ['keputusan' => $verdict, 'alasan' => $reason], $details));
    }

    private function decide(object $batch, array $keputusan, array $extra = [], $by = null)
    {
        return $this->login($by ?? $this->approver)->post('/approval/request-payment/'.$batch->id, ['keputusan' => $keputusan] + $extra + ['tanggal_bayar' => '2026-12-14']);
    }

    public function test_menu_migration_registers_approval_without_granting_access(): void
    {
        $menu = DB::table('ms_menu')->where('kode', 'approval_request_payment')->first();
        $this->assertSame('/approval/request-payment', $menu->link);
        $this->assertSame('m_pembayaran', DB::table('ms_menu')->where('id', $menu->parent_id)->value('kode'));
        $this->assertEqualsCanonicalizing(['lihat', 'approve'], DB::table('ms_menu_aksi')->where('id_menu', $menu->id)->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->where('id_menu', $menu->id)->count());
        (require base_path('database/migrations/2026_12_14_100000_menu_approval_request_payment.php'))->up(); // idempoten
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'approval_request_payment')->count());
    }

    public function test_queue_lists_waiting_batches_only_and_needs_view_access(): void
    {
        [$waiting] = $this->batch([$this->doc()]);
        [$done, $details] = $this->batch([$this->doc()]);
        $this->decide($done, $this->verdict($details))->assertSessionHasNoErrors();
        $rows = $this->login($this->approver)->getJson('/approval/request-payment/data?draw=1&start=0&length=25')->assertOk()->json('data');
        $this->assertSame([$waiting->nomor], array_column($rows, 'nomor'));
        $this->assertSame(1, (int) $rows[0]['jumlah_dokumen']);
        $this->login($this->approver)->get('/approval/request-payment')->assertOk();
        $this->login($this->staf)->get('/approval/request-payment')->assertForbidden();
        $this->login($this->staf)->getJson('/approval/request-payment/data?draw=1&start=0&length=25')->assertForbidden();
        $this->login($this->finance)->get('/approval/request-payment/'.$waiting->id)->assertOk();
        $this->login($this->staf)->get('/approval/request-payment/'.$waiting->id)->assertForbidden();
        $this->login($this->approver)->get('/approval/request-payment/999999')->assertNotFound();
    }

    public function test_approving_marks_pengajuan_biaya_paid_and_closes_the_batch(): void
    {
        $a = $this->doc(['total' => '1000000.00']);
        $b = $this->doc(['jenis' => 'direct_payment', 'total' => '250000.00']);
        [$batch, $details] = $this->batch([$a, $b]);
        $this->decide($batch, $this->verdict($details), ['keterangan_bayar' => 'TRF-001'])->assertSessionHasNoErrors()->assertRedirect('/approval/request-payment')->assertSessionHas('success');
        $paid = DB::table('pengajuan_biaya')->whereIn('id', [$a, $b])->orderBy('id')->get();
        foreach ($paid as $row) {
            $this->assertSame('paid', $row->status);
            $this->assertSame($this->approver->id_user, (int) $row->paid_by);
            $this->assertSame('2026-12-14', substr((string) $row->paid_date, 0, 10));
            $this->assertSame('TRF-001', $row->paid_keterangan);
        }
        $fresh = DB::table('rp_pengajuan')->where('id', $batch->id)->first();
        $this->assertSame('selesai', $fresh->status);
        $this->assertSame($this->approver->id_user, (int) $fresh->decided_by);
        $this->assertSame(['disetujui', 'disetujui'], DB::table('rp_pengajuan_detail')->where('id_rp_pengajuan', $batch->id)->orderBy('id')->pluck('keputusan')->all());
        $this->assertSame(2, DB::table('rp_pengajuan_detail')->where('kunci', 1)->count(), 'Pengajuan yang disetujui tetap terkunci');
        $this->assertSame(0, DB::table('rp_reject_log')->count());
        $this->assertSame([], $this->listing()->json('data'));
        $this->assertSame(2, DB::table('logs')->where('module', 'Pengajuan Biaya')->where('action', 'Tandai Paid')->count());
        $this->assertSame(1, DB::table('logs')->where('module', 'Request Payment')->where('action', 'Approve')->count());
        $this->assertStringNotContainsString('1234567890', (string) DB::table('logs')->where('action', 'Tandai Paid')->value('data'), 'Nomor rekening tidak ditulis ke log');
        $this->decide($batch, $this->verdict($details))->assertSessionHasErrors('status');
    }

    public function test_rejecting_requires_a_reason_unlocks_the_document_and_keeps_the_history(): void
    {
        $a = $this->doc();
        $b = $this->doc();
        [$batch, $details] = $this->batch([$a, $b]);
        $mixed = [$details[0]->id => ['keputusan' => 'setuju'], $details[1]->id => ['keputusan' => 'tolak', 'alasan' => '  Rekening tidak sesuai  ']];
        $this->decide($batch, [$details[0]->id => ['keputusan' => 'setuju'], $details[1]->id => ['keputusan' => 'tolak', 'alasan' => '  ']])->assertSessionHasErrors('keputusan');
        $this->assertSame('menunggu', DB::table('rp_pengajuan')->where('id', $batch->id)->value('status'), 'Gagal = tidak ada yang berubah');
        $this->assertSame('disetujui', DB::table('pengajuan_biaya')->where('id', $a)->value('status'));
        $this->decide($batch, $mixed)->assertSessionHasNoErrors();
        $this->assertSame(['paid', 'disetujui'], DB::table('pengajuan_biaya')->whereIn('id', [$a, $b])->orderBy('id')->pluck('status')->all());
        $rejected = DB::table('rp_pengajuan_detail')->where('id', $details[1]->id)->first();
        $this->assertSame(['ditolak', 'Rekening tidak sesuai', null], [$rejected->keputusan, $rejected->alasan_tolak, $rejected->kunci]);
        $log = DB::table('rp_reject_log')->first();
        $this->assertSame([$b, $batch->id, 'Rekening tidak sesuai', $this->approver->id_user], [(int) $log->id_pengajuan_biaya, (int) $log->id_rp_pengajuan, $log->alasan, (int) $log->oleh]);
        $row = $this->listing()->json('data.0');
        $this->assertSame($b, (int) $row['id'], 'Pengajuan yang ditolak muncul lagi di daftar Request');
        $this->assertSame('Rekening tidak sesuai', $row['alasan_tolak_terakhir']);
        $this->submit([$this->item($b)])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('rp_pengajuan_detail')->where('id_pengajuan_biaya', $b)->where('kunci', 1)->count());
        $this->assertSame(1, DB::table('logs')->where('module', 'Request Payment')->where('action', 'Approve')->count());
    }

    public function test_rejecting_every_document_is_logged_as_reject(): void
    {
        [$batch, $details] = $this->batch([$this->doc()]);
        $this->decide($batch, $this->verdict($details, 'tolak', 'Nominal salah'))->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('logs')->where('module', 'Request Payment')->where('action', 'Reject')->count());
        $this->assertSame(0, DB::table('logs')->where('action', 'Tandai Paid')->count());
    }

    public function test_invalid_decisions_change_nothing(): void
    {
        $a = $this->doc();
        $b = $this->doc();
        [$batch, $details] = $this->batch([$a, $b]);
        $both = $this->verdict($details);
        $cases = [
            'keputusan tidak lengkap' => [[$details[0]->id => ['keputusan' => 'setuju']], [], 'keputusan'],
            'detail milik batch lain' => [$both + [999999 => ['keputusan' => 'setuju']], [], 'keputusan'],
            'nilai keputusan tidak dikenal' => [[$details[0]->id => ['keputusan' => 'mungkin'], $details[1]->id => ['keputusan' => 'setuju']], [], 'keputusan.0.keputusan'],
            'tanggal bayar kosong' => [$both, ['tanggal_bayar' => ''], 'tanggal_bayar'],
            'tanggal bayar sebelum tanggal pengajuan' => [$both, ['tanggal_bayar' => '2026-12-09'], 'tanggal_bayar'],
            'tanggal bayar di masa depan' => [$both, ['tanggal_bayar' => '2026-12-15'], 'tanggal_bayar'],
        ];
        foreach ($cases as $name => [$decisions, $extra, $field]) {
            $response = $this->login($this->approver)->post('/approval/request-payment/'.$batch->id, array_merge(['keputusan' => $decisions, 'tanggal_bayar' => '2026-12-14'], $extra));
            $response->assertSessionHasErrors();
            $this->assertSame('menunggu', DB::table('rp_pengajuan')->where('id', $batch->id)->value('status'), $name);
            $this->assertSame(['disetujui', 'disetujui'], DB::table('pengajuan_biaya')->whereIn('id', [$a, $b])->pluck('status')->all(), $name);
        }
        $this->login($this->approver)->post('/approval/request-payment/'.$batch->id, ['tanggal_bayar' => '2026-12-14'])->assertSessionHasErrors('keputusan');
        $this->assertSame(0, DB::table('rp_reject_log')->count());
    }

    public function test_a_document_that_left_waiting_payment_cannot_be_approved_and_nothing_is_half_applied(): void
    {
        $a = $this->doc();
        $b = $this->doc();
        [$batch, $details] = $this->batch([$a, $b]);
        DB::table('pengajuan_biaya')->where('id', $b)->update(['status' => 'batal']);
        $this->decide($batch, $this->verdict($details))->assertSessionHasErrors('keputusan');
        $this->assertSame('disetujui', DB::table('pengajuan_biaya')->where('id', $a)->value('status'), 'Pengajuan pertama tidak ikut menjadi Paid');
        $this->assertSame('menunggu', DB::table('rp_pengajuan')->where('id', $batch->id)->value('status'));
        $this->decide($batch, [$details[0]->id => ['keputusan' => 'setuju'], $details[1]->id => ['keputusan' => 'tolak', 'alasan' => 'Sudah dibatalkan']])->assertSessionHasNoErrors();
        $this->assertSame('paid', DB::table('pengajuan_biaya')->where('id', $a)->value('status'));
    }

    public function test_only_users_with_approve_access_who_do_not_own_the_batch_can_decide(): void
    {
        $a = $this->doc();
        [$batch, $details] = $this->batch([$a]);
        $both = $this->verdict($details);
        $this->decide($batch, $both, [], $this->staf)->assertForbidden();
        $this->grant($this->viewer, 'approval_request_payment', 'lihat');
        $this->decide($batch, $both, [], $this->viewer)->assertForbidden();
        $this->grant($this->finance, 'approval_request_payment', 'lihat', 'approve');
        $this->decide($batch, $both, [], $this->finance)->assertSessionHasErrors('pembuat');
        $own = $this->account('pemohon_rp');
        $this->grant($own, 'approval_request_payment', 'lihat', 'approve');
        DB::table('pengajuan_biaya')->where('id', $a)->update(['request_by' => $own->id_user]);
        $this->decide($batch, $both, [], $own)->assertSessionHasErrors('pembuat');
        $this->assertSame('menunggu', DB::table('rp_pengajuan')->where('id', $batch->id)->value('status'));
        $this->assertSame('disetujui', DB::table('pengajuan_biaya')->where('id', $a)->value('status'));
        $this->login($this->finance)->get('/approval/request-payment/'.$batch->id)->assertInertia(fn ($page) => $page->where('canDecide', false));
        $this->login($this->approver)->get('/approval/request-payment/'.$batch->id)->assertInertia(fn ($page) => $page->where('canDecide', true)->has('items', 1));
        $this->decide($batch, $both, [], $this->admin())->assertSessionHasNoErrors();
        $this->assertSame('paid', DB::table('pengajuan_biaya')->where('id', $a)->value('status'));
    }

    public function test_attachments_are_visible_to_approvers_but_not_to_outsiders(): void
    {
        $a = $this->doc();
        $this->submit([$this->item($a, ['lampiran' => [$this->pdf('invoice.pdf')]])])->assertSessionHasNoErrors();
        $batch = DB::table('rp_pengajuan')->first();
        $file = DB::table('rp_pengajuan_lampiran')->first();
        $this->login($this->approver)->get('/approval/request-payment/'.$batch->id)->assertOk()->assertInertia(fn ($page) => $page->where('items.0.lampiran.0.nama_file', 'invoice.pdf'));
        $this->login($this->approver)->get('/documents/request_payment/'.$file->id)->assertOk();
        $this->login($this->staf)->get('/documents/request_payment/'.$file->id)->assertForbidden();
    }

    public function test_manual_tandai_paid_is_closed_once_the_approval_menu_exists(): void
    {
        $id = $this->doc();
        $this->assertTrue(Expenses::paidViaRequestPayment());
        try {
            Expenses::transition($id, 'paid', ['paid_date' => '2026-12-14']);
            $this->fail('Tandai Paid manual seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pengajuan', $e->errors());
        }
        $this->assertSame('disetujui', DB::table('pengajuan_biaya')->where('id', $id)->value('status'));
        DB::table('ms_menu')->where('kode', 'approval_request_payment')->update(['aktif' => 0]);
        $this->assertFalse(Expenses::paidViaRequestPayment(), 'Tanpa menu approval aktif jalur manual tidak ditutup');
    }
}
