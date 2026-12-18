<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\Coa;
use Illuminate\Support\Facades\DB;

/** Halaman Payment (PAY-FR-01 – PAY-FR-04, PAY-FR-12, PAY-FR-17): izin, antrean, form bayar, pratinjau JSON, simpan, riwayat, unduh bukti. */
class PaymentPageTest extends PaymentTestCase
{
    private User $payer;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->payer = $this->account('payer_pay');
        $this->reader = $this->account('reader_pay');
        $this->grant($this->payer, 'payment', 'lihat', 'tambah');
        $this->grant($this->reader, 'payment', 'lihat');
    }

    private function data(string $query, ?User $by = null)
    {
        return $this->login($by ?? $this->payer)->getJson('/payment/data?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => 25]).'&'.$query);
    }

    public function test_the_menu_exists_with_its_actions_and_nobody_gets_access_automatically(): void
    {
        $this->assertSame(['lihat', 'tambah'], DB::table('ms_menu_aksi')->where('id_menu', DB::table('ms_menu')->where('kode', 'payment')->value('id'))->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(['lihat'], DB::table('ms_menu_aksi')->where('id_menu', DB::table('ms_menu')->where('kode', 'record_payment')->value('id'))->pluck('aksi')->all());
        $this->login($this->staf)->get('/payment')->assertForbidden();
        $this->login($this->staf)->getJson('/payment/data?draw=1&start=0&length=25')->assertForbidden();
    }

    public function test_the_queue_shows_approved_transfers_with_their_figures(): void
    {
        $t = $this->approvedTransfer([['id' => $this->doc()]], ['admin' => '2500', 'bearer' => 'company']);
        $row = $this->data('tab=antrean')->assertOk()->json('data.0');
        $this->assertSame($t, (int) $row['id']);
        $this->assertEquals([1000000, 1000000, 1002500, 1], [$row['net'], $row['transfer'], $row['bank_total'], $row['jumlah_dokumen']]);
        $this->assertSame('PT Vendor', $row['nama']);
        $this->assertSame(1, $this->data('tab=antrean&q=Vendor')->json('recordsFiltered'));
        $this->assertSame(0, $this->data('tab=antrean&q=tidakada')->json('recordsFiltered'));
        $this->assertSame(0, $this->data('tab=riwayat')->json('recordsTotal'));
    }

    public function test_page_props_do_not_carry_cleared_filters_and_expose_rights(): void
    {
        $this->login($this->reader)->get('/payment?tab=&q=&dari=&sampai=')->assertOk()->assertInertia(fn ($page) => $page->where('filters', ['tab' => 'riwayat'])->where('canPay', false)->where('canRecord', false));
        $this->login($this->payer)->get('/payment?tab=riwayat&q=BK')->assertInertia(fn ($page) => $page->where('filters', ['tab' => 'riwayat', 'q' => 'BK'])->where('canPay', true));
    }

    public function test_the_pay_form_needs_the_add_right_and_an_approved_transfer(): void
    {
        $t = $this->approvedTransfer([['id' => $this->doc()]]);
        $this->login($this->reader)->get('/payment/bayar/'.$t)->assertForbidden();
        $this->login($this->payer)->get('/payment/bayar/'.$t)->assertOk()->assertInertia(fn ($page) => $page->component('Payment/Bayar')->where('transfer.id', $t)->has('docs', 1)
            ->where('docs.0.coa_options', ['1301-01-01' => 'Piutang Kasbon'])->where('plan.bank', '1000000.00')->has('banks', 1));
        DB::table('rp_transfer')->where('id', $t)->update(['status' => 'dibatalkan']);
        $this->login($this->payer)->get('/payment/bayar/'.$t)->assertRedirect('/payment')->assertSessionHasErrors('status');
        $this->login($this->payer)->get('/payment/bayar/999999')->assertNotFound();
    }

    public function test_the_pay_form_lists_missing_master_data_with_links_only_for_users_who_may_open_them(): void
    {
        $t = $this->approvedTransfer([['id' => $this->doc()]]);
        $this->login($this->payer)->get('/payment/bayar/'.$t)->assertInertia(fn ($page) => $page->where('readiness', []));

        DB::table('coa_expense')->where('jenis_pengeluaran', 'Kasbon')->delete();
        DB::table('ms_bank')->update(['deleted' => '1']);
        Coa::query()->where('no_perkiraan', '7201-01-04')->delete();
        $this->login($this->payer)->get('/payment/bayar/'.$t)->assertOk()->assertInertia(fn ($page) => $page
            ->where('readiness.0.kode', 'coa_expense')->where('readiness.0.link', '/master/coa-expense')->where('readiness.0.boleh', false)
            ->where('readiness.1.kode', 'bank')->where('readiness.1.link', '/master/bank')->where('readiness.1.boleh', false)
            ->where('readiness.2.kode', 'coa_tetap')->where('readiness.2.link', null)->where('readiness.2.boleh', false)->has('readiness', 3));

        $this->grant($this->payer, 'master_data.coa_expense', 'lihat');
        $this->login($this->payer)->get('/payment/bayar/'.$t)->assertInertia(fn ($page) => $page->where('readiness.0.boleh', true)->where('readiness.1.boleh', false));

        $this->login($this->payer)->post('/payment/bayar/'.$t, $this->input($t) + ['bukti' => $this->bukti()])->assertSessionHasErrors();
        $this->assertSame(0, DB::table('rp_payment')->count());
    }

    public function test_preview_returns_the_journal_as_json_and_reports_problems_as_422(): void
    {
        $t = $this->approvedTransfer([['id' => $this->doc()]]);
        $input = $this->input($t);
        $this->login($this->reader)->postJson('/payment/bayar/'.$t.'/preview', $input)->assertForbidden();
        $this->login($this->payer)->postJson('/payment/bayar/'.$t.'/preview', $input)->assertOk()->assertJsonPath('plan.net', '1000000.00')->assertJsonCount(2, 'rows');
        $this->login($this->payer)->postJson('/payment/bayar/'.$t.'/preview', ['coa' => []] + $input)->assertStatus(422)->assertJsonValidationErrors('coa');
        $this->assertSame(0, DB::table('rp_payment')->count());
    }

    public function test_saving_creates_the_payment_and_lists_it_in_the_history(): void
    {
        $a = $this->doc();
        $t = $this->approvedTransfer([['id' => $a]], ['admin' => '2500']);
        $input = $this->input($t) + ['bukti' => $this->bukti(2)];
        $this->login($this->reader)->post('/payment/bayar/'.$t, $input)->assertForbidden();
        $this->login($this->payer)->post('/payment/bayar/'.$t, ['bukti' => []] + $input)->assertSessionHasErrors('bukti');
        $this->login($this->payer)->post('/payment/bayar/'.$t, $input)->assertSessionHasNoErrors()->assertRedirect('/payment?tab=riwayat')->assertSessionHas('success');
        $payment = DB::table('rp_payment')->first();
        $this->assertSame('BK-1226-0001', $payment->no_payment);
        $this->assertSame('paid', DB::table('pengajuan_biaya')->where('id', $a)->value('status'));
        $this->assertSame([], $this->data('tab=antrean')->json('data'));
        $row = $this->data('tab=riwayat')->json('data.0');
        $this->assertSame(['BK-1226-0001', '2026/BBK/XII/01', 1], [$row['no_payment'], $row['bbk_no'], (int) $row['jumlah_dokumen']]);
        $this->assertEquals(1000000, $row['payment_bank'] + $row['bank_charge']);
        $this->login($this->payer)->post('/payment/bayar/'.$t, $input)->assertSessionHasErrors('status');
    }

    public function test_proof_files_open_only_for_payment_or_record_readers(): void
    {
        $t = $this->approvedTransfer([['id' => $this->doc()]]);
        $this->login($this->payer)->post('/payment/bayar/'.$t, $this->input($t) + ['bukti' => $this->bukti()])->assertSessionHasNoErrors();
        $file = DB::table('rp_payment_file')->first();
        $this->login($this->reader)->get('/documents/payment/'.$file->id)->assertOk();
        $this->login($this->staf)->get('/documents/payment/'.$file->id)->assertForbidden();
        $recordReader = $this->account('rec_pay');
        $this->grant($recordReader, 'record_payment', 'lihat');
        $this->login($recordReader)->get('/documents/payment/'.$file->id)->assertOk();
    }
}
