<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\Payments;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Record Payment (PAY-FR-13 – PAY-FR-16): tab, filter, rencana vs aktual, detail, voucher BBK, export, izin. */
class RecordPaymentTest extends PaymentTestCase
{
    private User $reader;

    private int $same;

    private int $diff;

    protected function setUp(): void
    {
        parent::setUp();
        Auth::login($this->finance);
        $this->reader = $this->account('reader_rec');
        $this->grant($this->reader, 'record_payment', 'lihat');
        $a = $this->approvedTransfer([['id' => $this->doc()]], ['admin' => '2500', 'bearer' => 'recipient', 'nama' => 'PT Sesuai']);
        $this->same = Payments::pay($a, $this->input($a), $this->bukti())->id;
        $b = $this->approvedTransfer([['id' => $this->doc(['jenis' => 'direct_payment'])]], ['admin' => '2500', 'bearer' => 'recipient', 'nama' => 'PT Beda']);
        $this->diff = Payments::pay($b, $this->input($b, ['actual_bearer' => 'company', 'payment_bank' => '1000000', 'bank_charge' => '6500', 'keterangan' => 'Bank memotong Rp 6.500', 'tgl_bayar' => '2026-12-13']), $this->bukti())->id;
    }

    private function data(string $query, ?User $by = null)
    {
        return $this->login($by ?? $this->reader)->getJson('/record-payment/data?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => 25]).'&'.$query);
    }

    public function test_it_needs_the_record_payment_right(): void
    {
        $this->login($this->staf)->get('/record-payment')->assertForbidden();
        $this->login($this->staf)->getJson('/record-payment/data?draw=1&start=0&length=25')->assertForbidden();
        $this->login($this->staf)->get('/record-payment/'.$this->same)->assertForbidden();
        $this->login($this->staf)->get('/record-payment/'.$this->same.'/voucher')->assertForbidden();
        $this->login($this->staf)->get('/record-payment/export')->assertForbidden();
        $this->login($this->reader)->get('/record-payment')->assertOk()->assertInertia(fn ($page) => $page->component('Payment/Record')->where('filters', ['tab' => 'semua']));
    }

    public function test_rows_carry_the_plan_the_actual_and_the_differences(): void
    {
        $rows = collect($this->data('tab=semua')->assertOk()->json('data'))->keyBy('nama');
        $this->assertSame(2, $this->data('tab=semua')->json('recordsTotal'));
        $same = $rows['PT Sesuai'];
        $this->assertEquals([997500, 1000000, 1000000, 1000000], [$same['plan_transfer'], $same['plan_bank'], $same['bank_total'], $same['net']]);
        $this->assertSame([], $same['perbedaan']);
        $diff = $rows['PT Beda'];
        $this->assertEquals([997500, 1000000, 1006500], [$diff['plan_transfer'], $diff['plan_bank'], $diff['bank_total']]);
        $this->assertSame(['Penanggung biaya bank', 'Biaya bank', 'Transfer diterima penerima', 'Total keluar bank'], $diff['perbedaan']);
    }

    public function test_tabs_split_payments_by_difference(): void
    {
        $this->assertSame(['PT Beda'], array_column($this->data('tab=beda')->json('data'), 'nama'));
        $this->assertSame(['PT Sesuai'], array_column($this->data('tab=sesuai')->json('data'), 'nama'));
        $this->login($this->reader)->getJson('/record-payment/data?draw=1&start=0&length=25&tab=lainnya')->assertStatus(422);
    }

    public function test_search_and_date_filters(): void
    {
        $this->assertSame(['PT Beda'], array_column($this->data('q=Beda')->json('data'), 'nama'));
        $this->assertSame(1, $this->data('q=BBK%2FXII%2F01')->json('recordsFiltered'));
        $this->assertSame(['PT Beda'], array_column($this->data('dari=2026-12-13&sampai=2026-12-13')->json('data'), 'nama'));
        $this->assertSame(['PT Sesuai'], array_column($this->data('dari=2026-12-14')->json('data'), 'nama'));
        $this->assertSame(0, $this->data('q=tidakada')->json('recordsFiltered'));
    }

    public function test_cleared_filters_are_not_passed_to_the_table_as_null_text(): void
    {
        $this->login($this->reader)->get('/record-payment?tab=beda&q=&dari=&sampai=')->assertOk()->assertInertia(fn ($page) => $page->where('filters', ['tab' => 'beda']));
    }

    public function test_the_detail_shows_documents_journal_files_and_the_comparison(): void
    {
        $this->login($this->reader)->get('/record-payment/'.$this->diff)->assertOk()->assertInertia(fn ($page) => $page->component('Payment/Detail')->where('payment.no_payment', 'BK-1226-0002')
            ->where('payment.bbk_no', '2026/BBK/XII/02')->has('docs', 1)->has('files', 1)->where('docs.0.coa_beban', '6101-01-01')->where('differences.0.beda', true)
            ->where('differences.3.aktual', '1006500.00')->where('plan.bank', '1000000.00'));
        $this->login($this->reader)->get('/record-payment/999999')->assertNotFound();
        $journal = DB::table('tr_jurnal')->where('jenis_transaksi', 'payment')->where('no_transaksi', DB::table('rp_payment')->where('id', $this->diff)->value('no_payment'))->get();
        $this->assertEquals($journal->sum('debit'), $journal->sum('kredit'));
    }

    public function test_the_voucher_is_a_pdf_and_is_logged(): void
    {
        $res = $this->login($this->reader)->get('/record-payment/'.$this->same.'/voucher')->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertSame(1, DB::table('logs')->where('module', 'Record Payment')->where('action', 'Cetak')->count());
        DB::table('tr_jurnal')->where('jenis_transaksi', 'payment')->where('no_transaksi', DB::table('rp_payment')->where('id', $this->same)->value('no_payment'))->delete();
        $this->login($this->reader)->get('/record-payment/'.$this->same.'/voucher')->assertStatus(422);
    }

    public function test_export_follows_the_filters_and_is_logged(): void
    {
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('ZipArchive tidak tersedia di PHP uji ini.');
        }
        $res = $this->login($this->reader)->get('/record-payment/export?tab=beda')->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $res->headers->get('Content-Type'));
        $this->assertSame(1, DB::table('logs')->where('module', 'Record Payment')->where('action', 'Export')->count());
    }
}
