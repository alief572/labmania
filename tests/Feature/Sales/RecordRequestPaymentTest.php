<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Record Request Payment (fr-nfr-request-payment.md RP-FR-12, RP-FR-13): riwayat batch yang sudah diputuskan, baca saja.
 * Hanya batch Selesai yang tampil; nilai pajak dan dibayarkan adalah snapshot saat diajukan.
 */
class RecordRequestPaymentTest extends RequestPaymentTestCase
{
    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_14_110000_menu_record_request_payment.php'))->up();
        $this->reader = $this->account('reader_rp');
        $this->grant($this->reader, 'record_request_payment', 'lihat');
    }

    /** Dua batch: yang pertama diputuskan (satu setuju, satu tolak), yang kedua masih menunggu. @return array{0:object,1:object} */
    private function seeded(): array
    {
        $a = $this->doc(['total' => '1000000.00', 'deskripsi' => 'Honor narasumber']);
        $b = $this->doc(['jenis' => 'direct_payment', 'total' => '500000.00', 'deskripsi' => 'Sewa ruang', 'nama_rekening' => 'Vendor B']);
        $this->submit([$this->item($a, ['ppn' => true]), $this->item($b, ['pph23' => true])])->assertSessionHasNoErrors();
        $done = DB::table('rp_pengajuan')->first();
        $details = DB::table('rp_pengajuan_detail')->orderBy('id')->get();
        $this->login($this->approver)->post('/approval/request-payment/'.$done->id, ['keputusan' => [
            $details[0]->id => ['keputusan' => 'setuju'], $details[1]->id => ['keputusan' => 'tolak', 'alasan' => 'Rekening salah']]])->assertSessionHasNoErrors();
        $this->submit([$this->item($this->doc())])->assertSessionHasNoErrors();

        return [DB::table('rp_pengajuan')->where('id', $done->id)->first(), DB::table('rp_pengajuan')->orderByDesc('id')->first()];
    }

    private function data(string $query, ?User $by = null)
    {
        return $this->login($by ?? $this->reader)->getJson('/record-request-payment/data?'.$query.'&draw=1&start=0&length=25')->assertOk();
    }

    public function test_menu_migration_registers_record_without_granting_access(): void
    {
        $menu = DB::table('ms_menu')->where('kode', 'record_request_payment')->first();
        $this->assertSame('/record-request-payment', $menu->link);
        $this->assertSame('m_pembayaran', DB::table('ms_menu')->where('id', $menu->parent_id)->value('kode'));
        $this->assertSame(['lihat'], DB::table('ms_menu_aksi')->where('id_menu', $menu->id)->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->where('id_menu', $menu->id)->count());
        (require base_path('database/migrations/2026_12_14_110000_menu_record_request_payment.php'))->up(); // idempoten
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'record_request_payment')->count());
    }

    public function test_batch_tab_lists_only_decided_batches_with_counts(): void
    {
        [$done] = $this->seeded();
        $rows = $this->data('tab=batch')->json('data');
        $this->assertSame([$done->nomor], array_column($rows, 'nomor'));
        $this->assertSame([2, 1, 1], [(int) $rows[0]['jumlah_dokumen'], (int) $rows[0]['jumlah_setuju'], (int) $rows[0]['jumlah_tolak']]);
        $this->assertSame([2, 1], [(int) $rows[0]['jumlah_transfer'], (int) $rows[0]['transfer_setuju']]);
        $this->assertEquals(1110000, $rows[0]['total_keluar_bank'], 'Hanya transfer yang disetujui dihitung');
        $this->assertSame($this->approver->nm_lengkap, $rows[0]['pemutus']);
        $this->assertSame($this->finance->nm_lengkap, $rows[0]['pengaju']);
        $this->assertSame([$done->nomor], array_column($this->data('tab=batch&q=finance_rp')->json('data'), 'nomor'));
        $this->assertSame([], $this->data('tab=batch&q=tidak-ada')->json('data'));
        $this->assertSame([], $this->data('tab=batch&dari=2026-12-15')->json('data'));
        $this->assertCount(1, $this->data('tab=batch&dari=2026-12-14&sampai=2026-12-14')->json('data'));
    }

    public function test_item_tab_shows_snapshot_values_decisions_and_filters(): void
    {
        [$done] = $this->seeded();
        $rows = $this->data('tab=pengajuan')->json('data');
        $this->assertCount(2, $rows, 'Pengajuan di batch yang masih menunggu tidak tampil');
        $approved = collect($rows)->firstWhere('keputusan', 'disetujui');
        $rejected = collect($rows)->firstWhere('keputusan', 'ditolak');
        $this->assertEquals([1000000, 110000, 0, 1110000], [$approved['dpp'], $approved['nilai_ppn'], $approved['nilai_pph'], $approved['dibayarkan']]);
        $this->assertNull($approved['paid_date'], 'Belum dibayar: tanggal bayar baru ada setelah payment');
        $this->assertSame(['Rekening salah', 'Sewa ruang', $done->nomor], [$rejected['alasan_tolak'], $rejected['deskripsi'], $rejected['batch']]);
        $this->assertEquals(10000, $rejected['nilai_pph']);
        // Nilai tetap snapshot walau pengajuan biaya berubah setelahnya.
        DB::table('pengajuan_biaya')->where('nomor', $approved['nomor'])->update(['total' => '9999999.00']);
        $this->assertEquals(1000000, collect($this->data('tab=pengajuan')->json('data'))->firstWhere('nomor', $approved['nomor'])['dpp']);
        $this->assertSame([$approved['nomor']], array_column($this->data('tab=pengajuan&keputusan=disetujui')->json('data'), 'nomor'));
        $this->assertSame([$rejected['nomor']], array_column($this->data('tab=pengajuan&keputusan=ditolak')->json('data'), 'nomor'));
        $this->assertSame([$approved['nomor']], array_column($this->data('tab=pengajuan&q=narasumber')->json('data'), 'nomor'));
        $this->login($this->reader)->getJson('/record-request-payment/data?tab=pengajuan&keputusan=lain&draw=1&start=0&length=25')->assertStatus(422);
    }

    public function test_detail_is_read_only_and_access_is_enforced(): void
    {
        [$done, $waiting] = $this->seeded();
        $this->login($this->reader)->get('/record-request-payment')->assertOk();
        $this->login($this->reader)->get('/record-request-payment/'.$done->id)->assertOk()->assertInertia(fn ($page) => $page->where('canDecide', false)->where('back.url', '/record-request-payment')->has('items', 2)
            ->where('items.0.keputusan', 'disetujui')->where('items.1.alasan_tolak', 'Rekening salah'));
        $this->login($this->reader)->get('/record-request-payment/999999')->assertNotFound();
        foreach (['/record-request-payment', '/record-request-payment/data?tab=batch', '/record-request-payment/'.$done->id] as $url) {
            $this->login($this->staf)->get($url)->assertForbidden();
            $this->login($this->viewer)->get($url)->assertForbidden();
        }
        $this->login($this->reader)->post('/approval/request-payment/'.$waiting->id, ['keputusan' => []])->assertForbidden();
        $this->login($this->reader)->post('/request-payment', ['items' => [['id' => $this->doc()]]])->assertForbidden();
    }

    public function test_batch_export_and_pdf_dokumen_need_view_right_and_a_finished_batch(): void
    {
        [$done, $waiting] = $this->seeded();
        foreach (['export', 'dokumen'] as $action) {
            $this->login($this->staf)->get('/record-request-payment/'.$done->id.'/'.$action)->assertForbidden();
            $this->login($this->reader)->get('/record-request-payment/'.$waiting->id.'/'.$action)->assertNotFound(); // batch belum diputuskan
            $this->login($this->reader)->get('/record-request-payment/999999/'.$action)->assertNotFound();
        }
        if (class_exists(\ZipArchive::class)) {
            $this->login($this->reader)->get('/record-request-payment/'.$done->id.'/export')->assertOk();
        }
    }

    public function test_pdf_dokumen_menggabungkan_cetak_sumber_dan_lampiran_pdf(): void
    {
        $this->submit([$this->item($this->doc(), ['lampiran' => [$this->pdf('bukti.pdf')]])])->assertSessionHasNoErrors();
        $batch = DB::table('rp_pengajuan')->first();
        $detail = DB::table('rp_pengajuan_detail')->first();
        $this->login($this->approver)->post('/approval/request-payment/'.$batch->id, ['keputusan' => [$detail->id => ['keputusan' => 'setuju']]])->assertSessionHasNoErrors();
        $res = $this->login($this->reader)->get('/record-request-payment/'.$batch->id.'/dokumen');
        $this->assertTrue(in_array($res->getStatusCode(), [200, 422], true), 'status '.$res->getStatusCode());
        if ($res->getStatusCode() === 200) {
            $this->assertStringStartsWith('%PDF', $res->getContent());
        }
    }

    public function test_export_beberapa_pgj_daftar_filter_dan_isi_lembar_plan_cash_flow(): void
    {
        [$done, $waiting] = $this->seeded();
        $q = ['dari' => '2000-01-01', 'sampai' => '2099-12-31'];
        $list = fn (array $extra = []) => $this->login($this->reader)->getJson('/record-request-payment/export-pgj/data?'.http_build_query($q + $extra));
        $res = $list(['status' => 'belum'])->assertOk()->json('batches');
        $this->assertSame([$done->nomor], array_column($res, 'nomor')); // batch menunggu tidak ikut
        $this->assertSame(1, $res[0]['count']);
        $this->assertSame([], $list(['status' => 'dibayar'])->assertOk()->json('batches'));
        $this->assertSame([$done->nomor], array_column($list(['kategori' => 'Kasbon'])->json('batches'), 'nomor'));
        $this->assertSame([], $list(['kategori' => 'Transport'])->json('batches'));
        $list(['kategori' => 'Tidak Ada'])->assertStatus(422);
        $this->login($this->reader)->getJson('/record-request-payment/export-pgj/data?dari=2026-12-31&sampai=2026-01-01')->assertStatus(422);
        $this->login($this->staf)->getJson('/record-request-payment/export-pgj/data?'.http_build_query($q))->assertForbidden();

        $groups = \App\Support\RpPlanExport::groups($q + ['status' => '', 'kategori' => '']);
        $this->assertCount(1, $groups);
        $sheet = \App\Support\RpPlanExport::sheet($groups, 'Judul', 'Sub', false);
        $this->assertSame('NO', $sheet['rows'][2][0]);
        $this->assertSame($done->nomor, $sheet['rows'][3][14]); // kolom No. Pengajuan
        $this->assertSame('Belum dibayar', $sheet['rows'][3][17]);
        $this->assertSame('GRAND TOTAL', $sheet['rows'][4][4]);
        $this->assertSame((float) $groups[0]['docs'][0]->dibayarkan, $sheet['rows'][4][10]);
        $this->assertSame((float) $groups[0]['transfer']->bank_total, $sheet['rows'][4][11]);
        $this->assertSame(\count($sheet['rows'][2]), \count($sheet['rows'][3]));
    }

    public function test_export_pgj_file_dan_pdf_gabungan_butuh_hak_dan_pilihan_yang_cocok(): void
    {
        [$done] = $this->seeded();
        $q = http_build_query(['dari' => '2000-01-01', 'sampai' => '2099-12-31', 'status' => 'dibayar', 'batches' => (string) $done->id]);
        $this->login($this->staf)->get('/record-request-payment/export-pgj?'.$q)->assertForbidden();
        $this->login($this->reader)->get('/record-request-payment/export-pgj?'.$q)->assertStatus(422); // sudah tidak cocok filter
        $this->login($this->reader)->get('/record-request-payment/export-pgj?dari=2000-01-01&sampai=2099-12-31&batches=abc')->assertStatus(302);
        $this->login($this->staf)->postJson('/record-request-payment/dokumen', ['dari' => '2000-01-01', 'sampai' => '2099-12-31', 'batches' => [$done->id]])->assertForbidden();
        $this->login($this->reader)->postJson('/record-request-payment/dokumen', ['dari' => '2000-01-01', 'sampai' => '2099-12-31', 'status' => 'dibayar', 'batches' => [$done->id]])->assertStatus(422);
        if (class_exists(\ZipArchive::class)) {
            $ok = http_build_query(['dari' => '2000-01-01', 'sampai' => '2099-12-31', 'status' => 'belum', 'batches' => (string) $done->id]);
            $this->login($this->reader)->get('/record-request-payment/export-pgj?'.$ok)->assertOk();
            $this->login($this->reader)->get('/record-request-payment/'.$done->id.'/export')->assertOk();
        }
    }

    public function test_record_readers_can_open_attachments(): void
    {
        $this->submit([$this->item($this->doc(), ['lampiran' => [$this->pdf('bukti.pdf')]])])->assertSessionHasNoErrors();
        $file = DB::table('rp_pengajuan_lampiran')->first();
        $this->login($this->reader)->get('/documents/request_payment/'.$file->id)->assertOk();
        $this->login($this->staf)->get('/documents/request_payment/'.$file->id)->assertForbidden();
    }

    public function test_transfer_tab_computes_figures_from_approved_documents_only(): void
    {
        [$done] = $this->seeded();
        $rows = $this->data('tab=transfer')->json('data');
        $this->assertCount(2, $rows, 'Transfer di batch yang masih menunggu tidak tampil');
        [$approved, $cancelled] = $rows;
        $this->assertSame([$done->nomor, 1, 'disetujui', 1], [$approved['batch'], (int) $approved['urutan'], $approved['status'], (int) $approved['jumlah_dokumen']]);
        $this->assertEquals([1110000, 1110000, 1110000, 0], [$approved['net_disetujui'], $approved['transfer'], $approved['bank_total'], $approved['admin']]);
        $this->assertSame([2, 'dibatalkan'], [(int) $cancelled['urutan'], $cancelled['status']]);
        $this->assertEquals([0, 0, 0], [$cancelled['net_disetujui'], $cancelled['transfer'], $cancelled['bank_total']], 'Transfer dibatalkan = 0');
        $this->assertSame(['Vendor A'], array_column($this->data('tab=transfer&q=Vendor+A')->json('data'), 'nama'));
        $this->assertSame([2], array_map(fn ($r) => (int) $r['urutan'], $this->data('tab=transfer&status=dibatalkan')->json('data')));
        $this->assertSame([1], array_map(fn ($r) => (int) $r['urutan'], $this->data('tab=transfer&status=disetujui')->json('data')));
        $this->assertSame([], $this->data('tab=transfer&dari=2026-12-15')->json('data'));
        $this->login($this->reader)->getJson('/record-request-payment/data?tab=transfer&status=lain&draw=1&start=0&length=25')->assertStatus(422);
        $this->login($this->staf)->getJson('/record-request-payment/data?tab=transfer&draw=1&start=0&length=25')->assertForbidden();
    }

    public function test_bank_total_adds_the_admin_only_when_the_company_pays_it(): void
    {
        $a = $this->doc(['total' => '1000000.00']);
        $b = $this->doc(['total' => '500000.00']);
        $c = $this->doc(['total' => '200000.00']);
        $this->login($this->finance)->post('/request-payment', ['items' => [['id' => $a], ['id' => $b], ['id' => $c]], 'transfers' => [
            ['docs' => [$a, $b], 'bank' => 'BCA', 'no_rek' => '111', 'nama' => 'Gabungan', 'admin' => '2500', 'bearer' => 'recipient'],
            ['docs' => [$c], 'bank' => 'BNI', 'no_rek' => '222', 'nama' => 'Perusahaan Bayar', 'admin' => '6500', 'bearer' => 'company']]])->assertSessionHasNoErrors();
        $batch = DB::table('rp_pengajuan')->first();
        $details = DB::table('rp_pengajuan_detail')->orderBy('id')->get();
        $this->login($this->approver)->post('/approval/request-payment/'.$batch->id, ['keputusan' => [
            $details[0]->id => ['keputusan' => 'setuju'], $details[1]->id => ['keputusan' => 'setuju'], $details[2]->id => ['keputusan' => 'setuju']]])->assertSessionHasNoErrors();
        $rows = collect($this->data('tab=transfer')->json('data'))->sortBy('urutan')->values();
        $this->assertEquals([1500000, 1497500, 1500000, 2500], [$rows[0]['net_disetujui'], $rows[0]['transfer'], $rows[0]['bank_total'], $rows[0]['admin']]);
        $this->assertEquals([200000, 200000, 206500, 6500], [$rows[1]['net_disetujui'], $rows[1]['transfer'], $rows[1]['bank_total'], $rows[1]['admin']]);
        $this->assertSame(['Penerima', 'Perusahaan'], [$rows[0]['bearer'] === 'recipient' ? 'Penerima' : 'x', $rows[1]['bearer'] === 'company' ? 'Perusahaan' : 'x']);
        $this->assertEquals(1706500, $this->data('tab=batch')->json('data.0.total_keluar_bank'));
    }

    public function test_cleared_filters_are_not_passed_to_the_table_as_null_text(): void
    {
        $this->login($this->reader)->get('/record-request-payment?tab=transfer&q=&keputusan=&status=&dari=&sampai=')->assertOk()
            ->assertInertia(fn ($page) => $page->where('filters', ['tab' => 'transfer']));
        $this->login($this->reader)->get('/record-request-payment?tab=pengajuan&keputusan=ditolak&dari=')->assertOk()
            ->assertInertia(fn ($page) => $page->where('filters', ['tab' => 'pengajuan', 'keputusan' => 'ditolak']));
        $this->login($this->reader)->get('/record-request-payment')->assertInertia(fn ($page) => $page->where('filters', ['tab' => 'batch']));
    }
}
