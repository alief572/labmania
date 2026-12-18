<?php

namespace Tests\Feature\Sales;

use App\Support\RequestPayments;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Request Payment mode transfer (fr-nfr-request-payment.md RP-FR-16 – RP-FR-19; RE `Rp_transfer` Sendigs): tiap pengajuan tepat satu transfer,
 * rekening tujuan, nominal admin dan penanggungnya. Susunan yang salah ditolak tanpa efek tulis.
 */
class RequestPaymentTransferTest extends RequestPaymentTestCase
{
    private function trf(array $over = []): array
    {
        return $over + ['bank' => 'BCA', 'no_rek' => '9988776655', 'nama' => 'PT Vendor Jaya', 'admin' => '', 'bearer' => 'recipient'];
    }

    private function send(array $items, ?array $transfers)
    {
        return $this->login($this->finance)->post('/request-payment', ['items' => $items] + ($transfers === null ? [] : ['transfers' => $transfers]));
    }

    private function nothingWritten(): void
    {
        $this->assertSame(0, DB::table('rp_pengajuan')->count());
        $this->assertSame(0, DB::table('rp_transfer')->count());
        $this->assertSame(0, DB::table('rp_pengajuan_detail')->count());
    }

    public function test_migration_creates_transfer_table_and_nullable_detail_column(): void
    {
        $this->assertTrue(Schema::hasTable('rp_transfer'));
        $this->assertTrue(Schema::hasColumn('rp_pengajuan_detail', 'id_rp_transfer'));
        foreach (['id_rp_pengajuan', 'urutan', 'bank', 'no_rek', 'nama', 'admin', 'bearer', 'status', 'created_by', 'created_date', 'updated_by', 'updated_date'] as $column) {
            $this->assertTrue(Schema::hasColumn('rp_transfer', $column), $column);
        }
        $this->assertFalse(Schema::hasColumn('rp_transfer', 'id_payment'), 'Voucher dan pembayaran di luar cakupan');
        (require base_path('database/migrations/2026_12_15_090000_request_payment_transfer.php'))->up(); // idempoten
        $batch = DB::table('rp_pengajuan')->insertGetId(['nomor' => 'PGJ2612900', 'status' => 'selesai']);
        DB::table('rp_transfer')->insert(['id_rp_pengajuan' => $batch, 'urutan' => 1, 'bank' => 'BCA', 'no_rek' => '1', 'nama' => 'A']);
        $this->expectException(QueryException::class);
        DB::table('rp_transfer')->insert(['id_rp_pengajuan' => $batch, 'urutan' => 1, 'bank' => 'BCA', 'no_rek' => '1', 'nama' => 'A']);
    }

    public function test_without_a_transfer_layout_each_document_becomes_its_own_transfer_from_the_pengajuan_account(): void
    {
        $a = $this->doc(['bank' => 'Mandiri', 'no_rekening' => '1111', 'nama_rekening' => 'Vendor Satu', 'total' => '1000000.00']);
        $b = $this->doc(['bank' => 'BNI', 'no_rekening' => '2222', 'nama_rekening' => 'Vendor Dua', 'total' => '500000.00']);
        $this->submit([$this->item($a), $this->item($b, ['pph23' => true])])->assertSessionHasNoErrors();
        $transfers = DB::table('rp_transfer')->orderBy('urutan')->get();
        $this->assertSame([1, 2], $transfers->pluck('urutan')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(['Mandiri', '1111', 'Vendor Satu', 'recipient', 'menunggu'], [$transfers[0]->bank, $transfers[0]->no_rek, $transfers[0]->nama, $transfers[0]->bearer, $transfers[0]->status]);
        $this->assertSame(['BNI', '2222', 'Vendor Dua'], [$transfers[1]->bank, $transfers[1]->no_rek, $transfers[1]->nama]);
        $this->assertEquals([0, 0], [$transfers[0]->admin, $transfers[1]->admin]);
        $details = DB::table('rp_pengajuan_detail')->orderBy('id')->get();
        $this->assertSame([(int) $transfers[0]->id, (int) $transfers[1]->id], [(int) $details[0]->id_rp_transfer, (int) $details[1]->id_rp_transfer]);
    }

    public function test_documents_can_be_merged_into_one_transfer_with_admin_paid_by_the_recipient(): void
    {
        $a = $this->doc(['total' => '1000000.00']);
        $b = $this->doc(['jenis' => 'direct_payment', 'total' => '500000.00']);
        $this->send([$this->item($a), $this->item($b, ['pph23' => true])], [$this->trf(['docs' => [$a, $b], 'admin' => '2500', 'bearer' => 'recipient'])])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('rp_transfer')->count());
        $transfer = DB::table('rp_transfer')->first();
        $this->assertSame(['BCA', '9988776655', 'PT Vendor Jaya', 'recipient', 1], [$transfer->bank, $transfer->no_rek, $transfer->nama, $transfer->bearer, (int) $transfer->urutan]);
        $this->assertEquals(2500, $transfer->admin);
        $this->assertSame(2, DB::table('rp_pengajuan_detail')->where('id_rp_transfer', $transfer->id)->count());
        $net = DB::table('rp_pengajuan_detail')->where('id_rp_transfer', $transfer->id)->sum('dibayarkan');
        $this->assertEquals(1490000, $net);
        $this->assertSame(['1490000.00', '1487500.00', '1490000.00'], array_values(RequestPayments::totals($net, $transfer->admin, 'recipient')));
        $this->assertSame(1, DB::table('logs')->where('action', 'Ajukan')->count());
        $this->assertStringNotContainsString('9988776655', (string) DB::table('logs')->where('action', 'Ajukan')->value('data'), 'Nomor rekening tidak ditulis ke log');
    }

    public function test_documents_can_be_split_into_separate_transfers_with_their_own_bearer(): void
    {
        $a = $this->doc(['total' => '1000000.00']);
        $b = $this->doc(['total' => '700000.00']);
        $this->send([$this->item($a), $this->item($b)], [
            $this->trf(['docs' => [$b], 'admin' => '6500', 'bearer' => 'company', 'nama' => 'Vendor B']),
            $this->trf(['docs' => [(string) $a], 'admin' => '', 'nama' => 'Vendor A']),
        ])->assertSessionHasNoErrors();
        $transfers = DB::table('rp_transfer')->orderBy('urutan')->get();
        $this->assertSame(['Vendor B', 'company', 'Vendor A', 'recipient'], [$transfers[0]->nama, $transfers[0]->bearer, $transfers[1]->nama, $transfers[1]->bearer]);
        $this->assertSame([(int) $transfers[0]->id, (int) $transfers[1]->id], [(int) DB::table('rp_pengajuan_detail')->where('id_pengajuan_biaya', $b)->value('id_rp_transfer'), (int) DB::table('rp_pengajuan_detail')->where('id_pengajuan_biaya', $a)->value('id_rp_transfer')]);
    }

    /** @return array<string,array{0:array<string,mixed>}> */
    public static function invalidLayouts(): array
    {
        $ok = ['bank' => 'BCA', 'no_rek' => '9988776655', 'nama' => 'PT Vendor', 'admin' => '', 'bearer' => 'recipient'];

        return [
            'transfer kosong' => [['docs' => [], 'extra' => []] + $ok],
            'bank kosong' => [['bank' => '  '] + $ok],
            'bank terlalu panjang' => [['bank' => str_repeat('B', 101)] + $ok],
            'rekening berisi huruf' => [['no_rek' => '12AB34'] + $ok],
            'rekening hanya pemisah' => [['no_rek' => '---'] + $ok],
            'rekening terlalu panjang' => [['no_rek' => str_repeat('1', 81)] + $ok],
            'nama kosong' => [['nama' => ''] + $ok],
            'nama terlalu panjang' => [['nama' => str_repeat('N', 161)] + $ok],
            'karakter kontrol di bank' => [['bank' => "BC\x07A"] + $ok],
            'penanggung tidak dikenal' => [['bearer' => 'bank'] + $ok],
            'admin negatif' => [['admin' => '-100'] + $ok],
            'admin berisi huruf' => [['admin' => '2.500'] + $ok],
            'admin lebih dari dua desimal' => [['admin' => '10.123'] + $ok],
            'admin penerima melebihi nominal' => [['admin' => '999999999', 'bearer' => 'recipient'] + $ok],
            'total melebihi batas penyimpanan' => [['admin' => '999999999999999.99', 'bearer' => 'company'] + $ok],
        ];
    }

    /** @param array<string,mixed> $group */
    #[DataProvider('invalidLayouts')]
    public function test_invalid_transfer_details_are_rejected_without_side_effects(array $group): void
    {
        $a = $this->doc(['total' => '1000000.00']);
        $group += ['docs' => [$a]];
        unset($group['extra']);
        $this->send([$this->item($a, ['lampiran' => [$this->pdf('bukti.pdf')]])], [$group])->assertSessionHasErrors('transfers');
        $this->nothingWritten();
        $this->assertSame(0, DB::table('rp_pengajuan_lampiran')->count());
        $this->assertSame(0, count(glob($this->docRoot.'/uploads/request_payment/*') ?: []), 'Berkas lampiran dibersihkan');
    }

    public function test_every_document_must_be_in_exactly_one_transfer(): void
    {
        $a = $this->doc();
        $b = $this->doc();
        $c = $this->doc();
        $items = [$this->item($a), $this->item($b)];
        $cases = [
            'pengajuan tanpa transfer' => [$this->trf(['docs' => [$a]])],
            'pengajuan di dua transfer' => [$this->trf(['docs' => [$a, $b]]), $this->trf(['docs' => [$b]])],
            'pengajuan di luar batch' => [$this->trf(['docs' => [$a, $b, $c]])],
            'pengajuan tidak dikenal' => [$this->trf(['docs' => [$a, 999999]]), $this->trf(['docs' => [$b]])],
            'id bukan angka' => [$this->trf(['docs' => [$a, 'abc']]), $this->trf(['docs' => [$b]])],
            'ganda dalam satu transfer' => [$this->trf(['docs' => [$a, $a]]), $this->trf(['docs' => [$b]])],
            'terlalu banyak transfer' => [$this->trf(['docs' => [$a]]), $this->trf(['docs' => [$b]]), $this->trf(['docs' => [$b]])],
        ];
        foreach ($cases as $name => $layout) {
            $this->send($items, $layout)->assertSessionHasErrors('transfers');
            $this->nothingWritten();
        }
        $this->send($items, [$this->trf(['docs' => [$a, $b]])])->assertSessionHasNoErrors();
    }

    public function test_a_failing_second_transfer_rolls_back_the_whole_batch(): void
    {
        $a = $this->doc(['total' => '1000.00']);
        $b = $this->doc(['total' => '1000.00']);
        $this->send([$this->item($a), $this->item($b)], [$this->trf(['docs' => [$a]]), $this->trf(['docs' => [$b], 'admin' => '5000'])])->assertSessionHasErrors('transfers');
        $this->nothingWritten();
        $this->assertSame(['disetujui', 'disetujui'], DB::table('pengajuan_biaya')->orderBy('id')->pluck('status')->all());
        $this->assertCount(2, $this->listing()->json('data'), 'Pengajuan tetap muncul di daftar Request');
    }

    /** @return array<string,array{0:string,1:string,2:string,3:string,4:string,5:string}> */
    public static function totalCases(): array
    {
        return [
            'tanpa admin' => ['1000000', '0', 'recipient', '1000000.00', '1000000.00', '1000000.00'],
            'admin ditanggung penerima' => ['1000000', '2500', 'recipient', '1000000.00', '997500.00', '1000000.00'],
            'admin ditanggung perusahaan' => ['1000000', '6500', 'company', '1000000.00', '1000000.00', '1006500.00'],
            'penerima menerima nol' => ['2500', '2500', 'recipient', '2500.00', '0.00', '2500.00'],
            'pecahan sen' => ['1000.55', '0.50', 'recipient', '1000.55', '1000.05', '1000.55'],
        ];
    }

    #[DataProvider('totalCases')]
    public function test_totals_follow_the_admin_bearer_rule(string $net, string $admin, string $bearer, string $expectNet, string $expectTransfer, string $expectBank): void
    {
        $this->assertSame([$expectNet, $expectTransfer, $expectBank], array_values(RequestPayments::totals($net, $admin, $bearer)));
    }

    public function test_atur_page_carries_the_selection_and_tax_flags_in_the_address(): void
    {
        $a = $this->doc(['total' => '1000000.00', 'bank' => 'Mandiri', 'no_rekening' => '111', 'nama_rekening' => 'Vendor Satu']);
        $b = $this->doc(['jenis' => 'direct_payment', 'total' => '500000.00']);
        $url = '/request-payment/atur?ids='.$b.','.$a.'&ppn='.$a.'&pph21='.$b.'&pph23='.$a.','.$b;
        $this->login($this->finance)->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('RequestPayment/Atur')->has('documents', 2)
            ->where('documents.0.id', $b)->where('documents.0.jenis', 'direct_payment')->where('documents.0.pph21', true)->where('documents.0.pph23', false)->where('documents.0.ppn', false)
            ->where('documents.1.id', $a)->where('documents.1.ppn', true)->where('documents.1.pph23', true)->where('documents.1.pph21', false)
            ->where('documents.1.bank', 'Mandiri')->where('documents.1.nama_rekening', 'Vendor Satu')->where('documents.1.program', 'PJP-2611-001')->where('banks', []));
    }

    public function test_atur_page_suggests_banks_from_master_bank(): void
    {
        Schema::create('list_bank', function ($t) {
            $t->increments('id');
            $t->text('nama_bank')->nullable();
        });
        DB::table('list_bank')->insert([['nama_bank' => 'Mandiri'], ['nama_bank' => ' BCA '], ['nama_bank' => 'BCA'], ['nama_bank' => null], ['nama_bank' => '']]);
        $a = $this->doc();
        $this->login($this->finance)->get('/request-payment/atur?ids='.$a)->assertOk()->assertInertia(fn ($page) => $page->where('banks', ['BCA', 'Mandiri']));
    }

    public function test_atur_page_rejects_unavailable_documents_bad_input_and_missing_rights(): void
    {
        $open = $this->doc();
        $paid = $this->doc(['status' => 'paid']);
        $locked = $this->doc();
        $this->submit([$this->item($locked)])->assertSessionHasNoErrors();
        foreach ([$paid, $locked, 999999] as $id) {
            $this->login($this->finance)->get('/request-payment/atur?ids='.$open.','.$id)->assertRedirect('/request-payment')->assertSessionHasErrors('items');
        }
        foreach (['', 'ids=', 'ids=abc', 'ids=1,,2', 'ids='.$open.'&ppn=x'] as $query) {
            $this->login($this->finance)->get('/request-payment/atur?'.$query)->assertSessionHasErrors();
        }
        $this->login($this->finance)->get('/request-payment/atur?ids='.implode(',', range(1, RequestPayments::MAX_DOCS + 1)))->assertStatus(422);
        $this->login($this->viewer)->get('/request-payment/atur?ids='.$open)->assertForbidden();
        $this->login($this->staf)->get('/request-payment/atur?ids='.$open)->assertForbidden();
        $this->login($this->finance)->get('/request-payment/atur?ids='.$open)->assertOk();
        $this->login($this->finance)->get('/request-payment')->assertOk();
    }

    public function test_cleared_request_and_queue_filters_are_not_passed_to_the_table_as_null_text(): void
    {
        $this->login($this->finance)->get('/request-payment?q=&jenis=&dari=&sampai=')->assertOk()->assertInertia(fn ($page) => $page->where('filters', []));
        $this->login($this->finance)->get('/request-payment?jenis=kasbon&dari=')->assertOk()->assertInertia(fn ($page) => $page->where('filters', ['jenis' => 'kasbon']));
        $this->login($this->approver)->get('/approval/request-payment?q=')->assertOk()->assertInertia(fn ($page) => $page->where('filters', []));
    }
}
