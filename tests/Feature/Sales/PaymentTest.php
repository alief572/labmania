<?php

namespace Tests\Feature\Sales;

use App\Support\Payments;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/** Payment (fr-nfr-payment.md PAY-FR-01 – PAY-FR-11): antrean, rencana vs aktual, jurnal seimbang, nomor payment dan BBK, status Paid, rollback. */
class PaymentTest extends PaymentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingFinance();
    }

    private function pay(int $transfer, array $over = [], ?array $files = null)
    {
        return Payments::pay($transfer, $this->input($transfer, $over), $files ?? $this->bukti());
    }

    private function rejects(callable $fn, string $key): void
    {
        try {
            $fn();
            $this->fail('Seharusnya ditolak pada '.$key);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_the_queue_lists_only_approved_unpaid_transfers(): void
    {
        $a = $this->approvedTransfer([['id' => $this->doc()]]);
        $this->assertSame([$a], Payments::queue()->pluck('t.id')->map(fn ($v) => (int) $v)->all());
        $this->pay($a);
        $this->assertSame([], Payments::queue()->pluck('t.id')->all());
    }

    public function test_recipient_bearing_the_admin_balances_without_a_transfer_cost_line(): void
    {
        $t = $this->approvedTransfer([['id' => $this->doc()]], ['admin' => '2500', 'bearer' => 'recipient']);
        $payment = $this->pay($t);
        $this->assertSame([['1301-01-01', '1000000.00', '0.00'], ['1101-02-01', '0.00', '997500.00'], ['1101-02-01', '0.00', '2500.00']], $this->journalOf($payment->id));
        $this->assertSame(0, (int) $payment->ada_perbedaan);
        $this->assertEquals(0, $payment->selisih);
    }

    public function test_company_bearing_the_admin_adds_a_transfer_cost_debit(): void
    {
        $t = $this->approvedTransfer([['id' => $this->doc()]], ['admin' => '2500', 'bearer' => 'company']);
        $payment = $this->pay($t);
        $this->assertSame([['1301-01-01', '1000000.00', '0.00'], ['7201-01-04', '2500.00', '0.00'], ['1101-02-01', '0.00', '1000000.00'], ['1101-02-01', '0.00', '2500.00']], $this->journalOf($payment->id));
        $this->assertEquals(2500, $payment->selisih);
    }

    public function test_taxes_post_to_their_own_accounts_and_the_journal_still_balances(): void
    {
        $a = $this->doc();
        $b = $this->doc(['jenis' => 'direct_payment']);
        $t = $this->approvedTransfer([['id' => $a, 'ppn' => true, 'pph23' => true], ['id' => $b, 'pph21' => true]]);
        $payment = $this->pay($t);
        $rows = $this->journalOf($payment->id);
        $this->assertContains(['1106-01-06', '110000.00', '0.00'], $rows);
        $this->assertContains(['2104-01-03', '0.00', '20000.00'], $rows);
        $this->assertContains(['2104-01-02', '0.00', '25000.00'], $rows);
        $this->assertContains(['1301-01-01', '1000000.00', '0.00'], $rows);
        $this->assertContains(['6101-01-01', '1000000.00', '0.00'], $rows);
        $this->assertSame(array_sum(array_column($rows, 1)), array_sum(array_column($rows, 2)));
        $this->assertSame(2, DB::table('rp_payment_dokumen')->count());
    }

    public function test_paying_marks_documents_paid_and_the_transfer_paid(): void
    {
        $a = $this->doc();
        $t = $this->approvedTransfer([['id' => $a]]);
        $payment = $this->pay($t, ['tgl_bayar' => '2026-12-12']);
        $this->assertSame('dibayar', DB::table('rp_transfer')->where('id', $t)->value('status'));
        $doc = DB::table('pengajuan_biaya')->where('id', $a)->first();
        $this->assertSame(['paid', '2026-12-12', $payment->no_payment], [$doc->status, $doc->paid_date, $doc->paid_keterangan]);
        $this->assertSame(1, DB::table('logs')->where('module', 'Payment')->where('action', 'Bayar')->count());
        $this->assertSame(1, DB::table('logs')->where('module', 'Pengajuan Biaya')->where('action', 'Tandai Paid')->count());
        $this->assertStringNotContainsString('9988776655', (string) DB::table('logs')->where('module', 'Payment')->value('data'));
    }

    public function test_payment_and_bbk_numbers_run_per_month(): void
    {
        $first = $this->pay($this->approvedTransfer([['id' => $this->doc()]]));
        $second = $this->pay($this->approvedTransfer([['id' => $this->doc()]]));
        $this->assertSame(['BK-1226-0001', '2026/BBK/XII/01'], [$first->no_payment, $first->bbk_no]);
        $this->assertSame(['BK-1226-0002', '2026/BBK/XII/02'], [$second->no_payment, $second->bbk_no]);
        $this->travelTo(now()->setDate(2027, 1, 5)->startOfDay());
        $third = $this->pay($this->approvedTransfer([['id' => $this->doc(['tanggal' => '2027-01-02'])]]), ['tgl_bayar' => '2027-01-05']);
        $this->assertSame(['BK-0127-0001', '2027/BBK/I/01'], [$third->no_payment, $third->bbk_no]);
    }

    public function test_a_transfer_cannot_be_paid_twice(): void
    {
        $t = $this->approvedTransfer([['id' => $this->doc()]]);
        $this->pay($t);
        $this->rejects(fn () => $this->pay($t), 'status');
        $this->assertSame(1, DB::table('rp_payment')->count());
    }

    public function test_a_difference_from_the_plan_requires_a_note_and_is_flagged(): void
    {
        $t = $this->approvedTransfer([['id' => $this->doc()]], ['admin' => '2500', 'bearer' => 'recipient']);
        $diff = ['actual_bearer' => 'company', 'payment_bank' => '1000000', 'bank_charge' => '6500'];
        $this->rejects(fn () => $this->pay($t, $diff), 'keterangan');
        $payment = $this->pay($t, $diff + ['keterangan' => 'Bank memotong biaya Rp 6.500']);
        $this->assertSame(1, (int) $payment->ada_perbedaan);
        $this->assertEquals(6500, $payment->selisih);
        $this->assertSame('Bank memotong biaya Rp 6.500', $payment->keterangan);
    }

    public function test_free_bearer_requires_no_bank_charge_and_rejects_invalid_amounts(): void
    {
        $t = $this->approvedTransfer([['id' => $this->doc()]]);
        $this->rejects(fn () => $this->pay($t, ['actual_bearer' => 'free', 'bank_charge' => '1000', 'keterangan' => 'x']), 'bank_charge');
        $this->rejects(fn () => $this->pay($t, ['payment_bank' => '0']), 'payment_bank');
        $this->rejects(fn () => $this->pay($t, ['payment_bank' => '10.123']), 'payment_bank');
        $this->rejects(fn () => $this->pay($t, ['bank_charge' => '-5', 'keterangan' => 'x']), 'bank_charge');
        $this->rejects(fn () => $this->pay($t, ['actual_bearer' => 'lainnya']), 'actual_bearer');
        $this->assertSame(0, DB::table('rp_payment')->count());
    }

    public function test_date_bank_proof_and_accounts_are_validated(): void
    {
        $t = $this->approvedTransfer([['id' => $this->doc()]]);
        $this->rejects(fn () => $this->pay($t, ['tgl_bayar' => '2026-12-15']), 'tgl_bayar');
        $this->rejects(fn () => $this->pay($t, ['tgl_bayar' => '2026-12-09']), 'tgl_bayar');
        $this->rejects(fn () => $this->pay($t, ['tgl_bayar' => '14-12-2026']), 'tgl_bayar');
        $this->rejects(fn () => $this->pay($t, ['bank' => 9999]), 'bank');
        $this->rejects(fn () => $this->pay($t, [], []), 'bukti');
        $this->rejects(fn () => $this->pay($t, [], $this->bukti(11)), 'bukti');
        $this->rejects(fn () => $this->pay($t, ['coa' => []]), 'coa');
        $this->rejects(fn () => $this->pay($t, ['coa' => [DB::table('rp_pengajuan_detail')->value('id') => '6101-01-01']]), 'coa');
        $this->assertSame(0, DB::table('rp_payment')->count());
    }

    public function test_a_bank_without_a_coa_cannot_be_used(): void
    {
        DB::table('ms_bank')->where('id', $this->bank)->update(['coa_bank' => '']);
        $t = $this->approvedTransfer([['id' => $this->doc()]]);
        $this->rejects(fn () => $this->pay($t), 'bank');
    }

    public function test_a_missing_gl_account_rolls_everything_back_and_removes_the_proof_files(): void
    {
        $a = $this->doc();
        $t = $this->approvedTransfer([['id' => $a]]);
        DB::connection('gl_test')->table('coa_master')->where('no_perkiraan', '1106-01-06')->delete();
        $ppn = DB::table('rp_pengajuan_detail')->first();
        DB::table('rp_pengajuan_detail')->where('id', $ppn->id)->update(['nilai_ppn' => '110000.00']);
        $this->rejects(fn () => $this->pay($t), 'coa');
        $this->assertSame(['disetujui', 'disetujui', 0, 0], [DB::table('rp_transfer')->where('id', $t)->value('status'), DB::table('pengajuan_biaya')->where('id', $a)->value('status'),
            DB::table('rp_payment')->count(), DB::table('rp_payment_jurnal')->count()]);
        $this->assertSame([], File::exists($this->docRoot.'/uploads/payment') ? File::files($this->docRoot.'/uploads/payment') : []);
    }

    public function test_preview_returns_the_journal_without_writing(): void
    {
        $t = $this->approvedTransfer([['id' => $this->doc()]], ['admin' => '2500', 'bearer' => 'company']);
        $preview = Payments::preview($t, $this->input($t));
        $this->assertSame('1000000.00', $preview['plan']['transfer']);
        $this->assertSame('2500.00', $preview['actual']['adjustment']);
        $this->assertCount(4, $preview['rows']);
        $this->assertSame('Piutang Kasbon', $preview['rows'][0]['nm_coa']);
        $this->assertSame([0, 'disetujui'], [DB::table('rp_payment')->count(), DB::table('rp_transfer')->where('id', $t)->value('status')]);
    }

    public function test_only_coa_listed_for_the_document_type_are_offered(): void
    {
        $this->assertSame(['1301-01-01' => 'Piutang Kasbon'], Payments::coaOptions('kasbon'));
        $this->assertSame(['6101-01-01' => 'Beban Jasa', '6101-01-02' => 'Beban Lain'], Payments::coaOptions('direct_payment'));
    }

    public function test_a_document_that_is_no_longer_waiting_payment_blocks_the_payment(): void
    {
        $a = $this->doc();
        $t = $this->approvedTransfer([['id' => $a]]);
        DB::table('pengajuan_biaya')->where('id', $a)->update(['status' => 'batal']);
        $this->rejects(fn () => $this->pay($t), 'status');
    }

    public function test_proof_files_are_stored_privately_and_linked_to_the_payment(): void
    {
        $t = $this->approvedTransfer([['id' => $this->doc()]]);
        $payment = $this->pay($t, [], $this->bukti(2));
        $files = DB::table('rp_payment_file')->where('id_payment', $payment->id)->get();
        $this->assertCount(2, $files);
        foreach ($files as $file) {
            $this->assertStringStartsWith('uploads/payment/', $file->file_path);
            $this->assertFileExists($this->docRoot.'/'.$file->file_path);
        }
        $this->assertInstanceOf(UploadedFile::class, $this->bukti()[0]);
    }
}
