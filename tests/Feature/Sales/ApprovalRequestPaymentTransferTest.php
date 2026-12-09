<?php

namespace Tests\Feature\Sales;

use Illuminate\Support\Facades\DB;

/**
 * Approval Request Payment dengan transfer (fr-nfr-request-payment.md RP-FR-20; RE `save_decision`): rekening tujuan boleh dikoreksi, total transfer dihitung ulang
 * dari pengajuan yang disetujui, transfer tanpa pengajuan disetujui menjadi Dibatalkan, dan aturan admin penerima diperiksa pada total baru.
 */
class ApprovalRequestPaymentTransferTest extends RequestPaymentTestCase
{
    private function trf(array $docs, array $over = []): array
    {
        return ['docs' => $docs] + $over + ['bank' => 'BCA', 'no_rek' => '9988776655', 'nama' => 'PT Vendor '.implode('-', $docs), 'admin' => '', 'bearer' => 'recipient'];
    }

    /** @return array{0:object,1:list<object>,2:list<object>} batch, detail, transfer */
    private function batch(array $items, array $transfers): array
    {
        $this->login($this->finance)->post('/request-payment', ['items' => $items, 'transfers' => $transfers])->assertSessionHasNoErrors();
        $batch = DB::table('rp_pengajuan')->orderByDesc('id')->first();

        return [$batch, DB::table('rp_pengajuan_detail')->where('id_rp_pengajuan', $batch->id)->orderBy('id')->get()->all(), DB::table('rp_transfer')->where('id_rp_pengajuan', $batch->id)->orderBy('urutan')->get()->all()];
    }

    private function decide(object $batch, array $verdicts, array $extra = [], $by = null)
    {
        $keputusan = [];
        foreach ($verdicts as $detailId => $v) {
            $keputusan[$detailId] = $v === 'setuju' ? ['keputusan' => 'setuju'] : ['keputusan' => 'tolak', 'alasan' => 'Tidak sesuai'];
        }

        return $this->login($by ?? $this->approver)->post('/approval/request-payment/'.$batch->id, ['keputusan' => $keputusan] + $extra);
    }

    public function test_approving_everything_approves_every_transfer(): void
    {
        $a = $this->doc();
        $b = $this->doc();
        $c = $this->doc();
        [$batch, $details, $transfers] = $this->batch([['id' => $a], ['id' => $b], ['id' => $c]], [$this->trf([$a, $b]), $this->trf([$c])]);
        $this->decide($batch, array_fill_keys(array_column($details, 'id'), 'setuju'))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(['disetujui', 'disetujui'], DB::table('rp_transfer')->orderBy('urutan')->pluck('status')->all());
        $this->assertStringContainsString('2 transfer disetujui, 0 dibatalkan', (string) session('success'));
    }

    public function test_a_transfer_without_approved_documents_is_cancelled(): void
    {
        $a = $this->doc();
        $b = $this->doc();
        $c = $this->doc();
        [$batch, $details] = $this->batch([['id' => $a], ['id' => $b], ['id' => $c]], [$this->trf([$a, $b]), $this->trf([$c])]);
        $this->decide($batch, [$details[0]->id => 'setuju', $details[1]->id => 'tolak', $details[2]->id => 'tolak'])->assertSessionHasNoErrors();
        $this->assertSame(['disetujui', 'dibatalkan'], DB::table('rp_transfer')->orderBy('urutan')->pluck('status')->all(), 'Transfer gabungan tetap disetujui selama ada pengajuan yang disetujui');
        $this->assertSame(['disetujui', 'disetujui', 'disetujui'], DB::table('pengajuan_biaya')->whereIn('id', [$a, $b, $c])->orderBy('id')->pluck('status')->all());
        $this->assertSame(1, DB::table('logs')->where('module', 'Request Payment')->where('action', 'Approve')->count());
    }

    public function test_rejecting_everything_cancels_every_transfer(): void
    {
        $a = $this->doc();
        $b = $this->doc();
        [$batch, $details] = $this->batch([['id' => $a], ['id' => $b]], [$this->trf([$a]), $this->trf([$b])]);
        $this->decide($batch, array_fill_keys(array_column($details, 'id'), 'tolak'))->assertSessionHasNoErrors();
        $this->assertSame(['dibatalkan', 'dibatalkan'], DB::table('rp_transfer')->orderBy('urutan')->pluck('status')->all());
        $this->assertSame(1, DB::table('logs')->where('module', 'Request Payment')->where('action', 'Reject')->count());
    }

    public function test_the_approver_can_correct_the_destination_account_of_any_transfer(): void
    {
        $a = $this->doc();
        $b = $this->doc();
        [$batch, $details, $transfers] = $this->batch([['id' => $a], ['id' => $b]], [$this->trf([$a]), $this->trf([$b])]);
        $this->decide($batch, [$details[0]->id => 'setuju', $details[1]->id => 'tolak'], ['transfer_accounts' => [
            $transfers[0]->id => ['bank' => ' Mandiri ', 'no_rek' => '1234.5678-90', 'nama' => 'PT Baru'], $transfers[1]->id => ['bank' => 'BNI', 'no_rek' => '555', 'nama' => 'PT Lain']]])->assertSessionHasNoErrors();
        $rows = DB::table('rp_transfer')->orderBy('urutan')->get();
        $this->assertSame(['Mandiri', '1234.5678-90', 'PT Baru', 'disetujui'], [$rows[0]->bank, $rows[0]->no_rek, $rows[0]->nama, $rows[0]->status]);
        $this->assertSame(['BNI', '555', 'PT Lain', 'dibatalkan'], [$rows[1]->bank, $rows[1]->no_rek, $rows[1]->nama, $rows[1]->status]);
        $log = (string) DB::table('logs')->where('module', 'Request Payment')->where('action', 'Approve')->value('data');
        $this->assertStringContainsString('rekening tujuan dikoreksi', $log);
        foreach (['1234.5678-90', '9988776655', '555'] as $secret) {
            $this->assertStringNotContainsString($secret, $log, 'Nomor rekening tidak ditulis ke log');
        }
    }

    public function test_invalid_account_corrections_change_nothing(): void
    {
        $a = $this->doc();
        $b = $this->doc();
        [$batch, $details, $transfers] = $this->batch([['id' => $a]], [$this->trf([$a])]);
        [$other, , $otherTransfers] = $this->batch([['id' => $b]], [$this->trf([$b])]);
        $good = ['bank' => 'BCA', 'no_rek' => '123', 'nama' => 'PT'];
        $cases = [
            'transfer tidak dikenal' => [999999 => $good],
            'transfer milik batch lain' => [$otherTransfers[0]->id => $good],
            'rekening berisi huruf' => [$transfers[0]->id => ['no_rek' => '12AB'] + $good],
            'bank kosong' => [$transfers[0]->id => ['bank' => ''] + $good],
            'nama terlalu panjang' => [$transfers[0]->id => ['nama' => str_repeat('N', 161)] + $good],
            'bank terlalu panjang' => [$transfers[0]->id => ['bank' => str_repeat('B', 101)] + $good],
        ];
        foreach ($cases as $name => $accounts) {
            $this->decide($batch, [$details[0]->id => 'setuju'], ['transfer_accounts' => $accounts])->assertSessionHasErrors('transfers');
            $this->assertSame('menunggu', DB::table('rp_pengajuan')->where('id', $batch->id)->value('status'), $name);
            $this->assertSame('disetujui', DB::table('pengajuan_biaya')->where('id', $a)->value('status'), $name);
            $this->assertSame(['BCA', '9988776655'], [DB::table('rp_transfer')->where('id', $transfers[0]->id)->value('bank'), DB::table('rp_transfer')->where('id', $transfers[0]->id)->value('no_rek')], $name);
            $this->assertSame('menunggu', DB::table('rp_transfer')->where('id', $otherTransfers[0]->id)->value('status'), $name);
        }
        $this->decide($batch, [$details[0]->id => 'setuju'], ['transfer_accounts' => 'bukan-array'])->assertSessionHasErrors('transfer_accounts');
    }

    public function test_admin_paid_by_the_recipient_is_rechecked_against_the_approved_total(): void
    {
        $big = $this->doc(['total' => '1000000.00']);
        $small = $this->doc(['total' => '3000.00']);
        [$batch, $details] = $this->batch([['id' => $big], ['id' => $small]], [$this->trf([$big, $small], ['admin' => '5000', 'bearer' => 'recipient'])]);
        $this->decide($batch, [$details[0]->id => 'tolak', $details[1]->id => 'setuju'])->assertSessionHasErrors('transfers');
        $this->assertSame('menunggu', DB::table('rp_pengajuan')->where('id', $batch->id)->value('status'));
        $this->assertSame(['disetujui', 'disetujui'], DB::table('pengajuan_biaya')->whereIn('id', [$big, $small])->orderBy('id')->pluck('status')->all());
        $this->assertSame(0, DB::table('rp_reject_log')->count());
        $this->decide($batch, [$details[0]->id => 'setuju', $details[1]->id => 'tolak'])->assertSessionHasNoErrors();
        $this->assertSame('disetujui', DB::table('rp_transfer')->value('status'));
    }

    public function test_admin_paid_by_the_company_never_exceeds_the_approved_total(): void
    {
        $big = $this->doc(['total' => '1000000.00']);
        $small = $this->doc(['total' => '3000.00']);
        [$batch, $details] = $this->batch([['id' => $big], ['id' => $small]], [$this->trf([$big, $small], ['admin' => '5000', 'bearer' => 'company'])]);
        $this->decide($batch, [$details[0]->id => 'tolak', $details[1]->id => 'setuju'])->assertSessionHasNoErrors();
        $this->assertSame('disetujui', DB::table('rp_transfer')->value('status'));
    }

    public function test_detail_page_lists_transfers_with_server_side_figures(): void
    {
        $a = $this->doc(['total' => '1000000.00']);
        $b = $this->doc(['total' => '500000.00']);
        [$batch, $details, $transfers] = $this->batch([['id' => $a], ['id' => $b, 'pph23' => true]], [$this->trf([$a, $b], ['admin' => '2500', 'bearer' => 'recipient'])]);
        $this->login($this->approver)->get('/approval/request-payment/'.$batch->id)->assertOk()->assertInertia(fn ($page) => $page->where('canDecide', true)->has('transfers', 1)
            ->where('transfers.0.id', $transfers[0]->id)->where('transfers.0.nama', 'PT Vendor '.$a.'-'.$b)->where('transfers.0.status', 'menunggu')
            ->where('transfers.0.net', '1490000.00')->where('transfers.0.transfer', '1487500.00')->where('transfers.0.bank_total', '1490000.00')->where('transfers.0.bank', 'BCA')->where('transfers.0.no_rek', '9988776655')
            ->where('items.0.id_rp_transfer', $transfers[0]->id)->where('items.1.id_rp_transfer', $transfers[0]->id));
    }

    public function test_batches_without_transfers_still_decide_documents_normally(): void
    {
        $a = $this->doc();
        $batch = DB::table('rp_pengajuan')->insertGetId(['nomor' => 'PGJ2612800', 'status' => 'menunggu', 'jumlah_dokumen' => 1, 'total_dibayarkan' => 1000000, 'submitted_by' => $this->finance->id_user, 'submitted_date' => now()]);
        $detail = DB::table('rp_pengajuan_detail')->insertGetId(['id_rp_pengajuan' => $batch, 'id_pengajuan_biaya' => $a, 'dpp' => 1000000, 'dibayarkan' => 1000000, 'kunci' => 1]);
        $row = DB::table('rp_pengajuan')->where('id', $batch)->first();
        $this->login($this->approver)->get('/approval/request-payment/'.$batch)->assertOk()->assertInertia(fn ($page) => $page->has('transfers', 0)->where('items.0.id_rp_transfer', null));
        $this->decide($row, [$detail => 'setuju'])->assertSessionHasNoErrors();
        $this->assertSame('disetujui', DB::table('rp_pengajuan_detail')->where('id_pengajuan_biaya', $a)->value('keputusan'));
        $this->assertSame(0, DB::table('rp_transfer')->count());
    }

    public function test_record_detail_shows_the_decided_transfers(): void
    {
        (require base_path('database/migrations/2026_12_14_110000_menu_record_request_payment.php'))->up();
        $reader = $this->account('reader_trf');
        $this->grant($reader, 'record_request_payment', 'lihat');
        $a = $this->doc();
        $b = $this->doc();
        [$batch, $details, $transfers] = $this->batch([['id' => $a], ['id' => $b]], [$this->trf([$a]), $this->trf([$b])]);
        $this->decide($batch, [$details[0]->id => 'setuju', $details[1]->id => 'tolak'])->assertSessionHasNoErrors();
        $this->login($reader)->get('/record-request-payment/'.$batch->id)->assertOk()->assertInertia(fn ($page) => $page->where('canDecide', false)->has('transfers', 2)
            ->where('transfers.0.status', 'disetujui')->where('transfers.1.status', 'dibatalkan'));
    }
}
