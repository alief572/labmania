<?php

namespace Tests\Feature\Sales;

use App\Support\Participants;
use App\Support\ProfitLoss;
use Illuminate\Support\Facades\DB;

/** Syarat Close [PLK] dan Laporan Profit Loss Penjualan; memakai data kasbon Monitoring Budget. */
trait ProfitLossScenarios
{
    private function alasanClose6(): string
    {
        return implode(' ', Participants::blockers(DB::table('penjualan_program')->where('id', $this->program6)->first()));
    }

    public function test_profit_loss_revenue_discount_refund_and_top_terms(): void
    {
        DB::statement('PRAGMA foreign_keys = OFF');
        DB::table('penjualan_program')->where('id', $this->program6)->update(['harga_jual_peserta' => 100000, 'closed_date' => '2026-11-20 10:00:00']);
        $quotation = DB::table('quotation')->where('id_penjualan', $this->program6)->value('id');
        $snapshot = json_encode(['quotation' => ['diskon' => 5000, 'skema_harga' => 'peserta'], 'peserta' => [['id' => $this->person6], ['id' => 999]]]);
        $invoice = function (string $nomor, int $penjualan, string $status = 'invoiced') use ($quotation, $snapshot) {
            $id = DB::table('invoice')->insertGetId(['nomor' => $nomor, 'tanggal' => '2026-11-12', 'id_sales_order' => $status === 'batal' ? 2 : ($nomor === 'INV-1' ? 1 : 3), 'id_quotation' => $quotation, 'id_penjualan' => $this->program6,
                'cara_tagih' => 'satu', 'perlakuan_ppn' => 'PKP', 'penjualan' => $penjualan, 'dpp' => 0, 'ppn' => 0, 'biaya_lain' => 7000, 'total_tagihan' => $penjualan, 'piutang' => $penjualan, 'coa_penjualan' => 1, 'status' => $status, 'snapshot' => $snapshot]);
            foreach ([$this->person6, 999] as $person) {
                DB::table('invoice_peserta')->insert(['id_invoice' => $id, 'id_quotation_peserta' => $person, 'nama' => 'P', 'nominal' => 0]);
            }

            return $id;
        };
        // Dua termin satu quotation: peserta dan diskon dihitung sekali. Invoice Batal tidak dihitung.
        $first = $invoice('INV-1', 95000);
        $invoice('INV-2', 95000);
        $invoice('INV-X', 500000, 'batal');
        DB::table('sales_order_refund')->insert(['nomor' => 'RF-1', 'tanggal' => '2026-11-13', 'id_sales_order' => 1, 'revisi' => 0, 'id_invoice' => $first, 'id_konfirmasi_ulang' => 1, 'kunci_penerima' => 'company',
            'nominal_tagihan' => 20000, 'nominal_refund' => 20000, 'status' => 'selesai', 'alasan' => 'Uji', 'snapshot' => '{}']);

        $row = ProfitLoss::report(ProfitLoss::filters([]))['rows'][0];
        $this->assertSame([2, 190000.0, 10000.0, 20000.0, 170000.0], [$row['akt']['peserta'], $row['akt']['pendapatan'], $row['akt']['diskon'], $row['akt']['refund'], $row['akt']['bersih']]);
        // Plan 10 x 100.000; selisih = peserta (-8 x 100.000) + diskon (-10.000) + lainnya.
        $this->assertSame([1000000.0, -800000.0, -10000.0, 0.0], [$row['plan']['pendapatan'], $row['akt']['d_peserta'], $row['akt']['d_diskon'], $row['akt']['d_lain']]);
        $this->assertCount(3, $row['invoices']);
        $this->assertSame('RF-1', $row['refunds'][0]['nomor']);
        $this->assertCount(1, ProfitLoss::report(ProfitLoss::filters(['hasil' => 'untung']))['rows']);
        $this->assertCount(0, ProfitLoss::report(ProfitLoss::filters(['hasil' => 'rugi']))['rows']);
    }

    public function test_close_requires_reported_kasbon_and_no_pending_pengajuan(): void
    {
        $ids = $this->monitoringData6();
        $nomor = fn (string $k) => DB::table('pengajuan_biaya')->where('id', $ids[$k])->value('nomor');
        $this->assertStringContainsString('masih menunggu approval atau pembayaran: '.$nomor('d'), $this->alasanClose6());
        $this->assertStringContainsString('Expense Report Selesai: '.$nomor('a').', '.$nomor('c'), $this->alasanClose6());

        DB::table('pengajuan_biaya')->whereIn('id', [$ids['c'], $ids['d']])->update(['status' => 'batal']);
        DB::table('expense_report')->where('id', $ids['report'])->update(['status' => 'selesai']);
        $this->assertStringNotContainsString('Pengajuan biaya', $this->alasanClose6());
        $this->assertStringNotContainsString('Expense Report', $this->alasanClose6());
    }

    public function test_peserta_gratis_tidak_menahan_close_dan_dihitung_di_profit_loss(): void
    {
        DB::table('invoice')->delete();
        $belum = 'Masih ada peserta Deal belum ditagih.';
        $program = fn () => \App\Support\Sales::program($this->program6);
        $this->assertContains($belum, \App\Support\Participants::blockers($program()));
        $orang = \App\Support\Participants::query($this->program6)->get();
        $this->assertSame('Uninvoiced', \App\Support\Participants::enrichRows($orang)->first()->pembayaran);

        // Quotation gratis di program berbayar: pendapatan turun sebesar harga peserta gratis.
        DB::table('quotation')->where('id_penjualan', $this->program6)->update(['is_gratis' => 1]);
        DB::table('penjualan_program')->where('id', $this->program6)->update(['harga_jual_peserta' => 100000]);
        $this->assertNotContains($belum, \App\Support\Participants::blockers($program()));
        $this->assertSame('Gratis', \App\Support\Participants::enrichRows(\App\Support\Participants::query($this->program6)->get())->first()->pembayaran);
        $this->get('/manage-peserta/monitoring?tindak=uninvoiced');
        DB::table('penjualan_program')->where('id', $this->program6)->update(['closed_date' => '2026-11-20 10:00:00']);
        $r = ProfitLoss::report(ProfitLoss::filters([]));
        $a = $r['rows'][0]['akt'];
        $this->assertSame([1, 0.0, -100000.0, 1], [$a['peserta'], $a['pendapatan'], $a['d_gratis'], $a['n_gratis']]);
        $this->assertSame($a['pendapatan'] - $r['rows'][0]['plan']['pendapatan'], $a['d_peserta'] + $a['d_diskon'] + $a['d_gratis'] + $a['d_lain']);
        $this->assertSame([0, false], [$r['total']['gratis'], $r['rows'][0]['is_gratis']]);

        // Program gratis: pendapatan plan dan aktual Rp0, dihitung terpisah dari untung / rugi.
        DB::table('quotation')->update(['is_gratis' => 0]);
        DB::table('penjualan_program')->where('id', $this->program6)->update(['is_gratis' => 1, 'alasan_gratis' => 'CSR uji', 'harga_jual_peserta' => 0]);
        DB::table('penjualan_program_master')->where('id_penjualan', $this->program6)->update(['harga_jual_peserta' => 0]);
        $r = ProfitLoss::report(ProfitLoss::filters([]));
        $this->assertSame([1, 0, 1, 0.0, 0.0, 0], [$r['rows'][0]['akt']['peserta'], $r['total']['rugi'], $r['total']['gratis'], $r['rows'][0]['plan']['pendapatan'], abs($r['rows'][0]['akt']['d_gratis']), $r['rows'][0]['akt']['n_gratis']]);
        $this->get('/report/profit-loss/'.$this->program6.'/pdf')->assertOk();
        $this->get('/report/profit-loss/export')->assertOk();
    }

    public function test_program_gratis_close_tanpa_invoice_dengan_syarat_lain_tetap(): void
    {
        $ids = $this->monitoringData6();
        $url = '/manage-peserta/'.$this->program6.'/close';
        DB::table('invoice')->delete();
        DB::table('penjualan_program')->where('id', $this->program6)->update(['is_gratis' => 1, 'harga_jual_peserta' => 0, 'tgl_selesai' => '2026-11-14']);
        $this->assertStringNotContainsString('belum ditagih', $this->alasanClose6());
        $this->assertStringContainsString('Tanggal selesai acara belum lewat.', $this->alasanClose6());
        DB::table('penjualan_program')->where('id', $this->program6)->update(['tgl_selesai' => '2026-11-13']);
        DB::table('pengajuan_biaya')->whereIn('id', [$ids['c'], $ids['d']])->update(['status' => 'batal']);
        $this->assertStringContainsString('Kasbon belum punya Expense Report Selesai', $this->alasanClose6());
        $this->post($url)->assertSessionHasErrors('program');

        DB::table('expense_report')->where('id', $ids['report'])->update(['status' => 'selesai']);
        $this->assertSame('', $this->alasanClose6());
        $this->post($url)->assertSessionHasNoErrors();
        $row = ProfitLoss::report(ProfitLoss::filters([]))['rows'][0];
        $this->assertSame([true, 1, 0.0, 0.0], [$row['is_gratis'], $row['akt']['peserta'], $row['plan']['pendapatan'], $row['akt']['pendapatan']]);
        $this->assertSame(0.0 - $row['akt']['biaya'], $row['akt']['profit']);
    }

    public function test_profit_loss_counts_only_closed_programs_and_finished_costs(): void
    {
        $ids = $this->monitoringData6();
        $f = ProfitLoss::filters([]);
        $this->assertSame([], ProfitLoss::report($f)['rows']);

        DB::table('penjualan_program')->where('id', $this->program6)->update(['closed_date' => '2026-11-20 10:00:00']);
        $invoice = (float) DB::table('invoice')->where('id_penjualan', $this->program6)->where('status', 'invoiced')->sum('penjualan');
        $row = ProfitLoss::report($f)['rows'][0];
        // Kasbon yang laporannya belum Selesai tidak dihitung: hanya Direct Payment 20.000.
        $this->assertSame([20000.0, $invoice, $invoice - 20000.0], [$row['akt']['biaya'], $row['akt']['pendapatan'], $row['akt']['profit']]);

        DB::table('expense_report')->where('id', $ids['report'])->update(['status' => 'selesai']);
        $row = ProfitLoss::report($f)['rows'][0];
        $this->assertSame(50000.0, $row['akt']['biaya']);
        $this->assertSame($row['plan']['biaya'], (float) array_sum(array_column($row['items'], 'plan')));
        $this->assertSame($row['akt']['biaya'], (float) array_sum(array_column($row['items'], 'akt')));
        $this->assertSame($row['akt']['pendapatan'] - $row['plan']['pendapatan'], $row['akt']['d_peserta'] + $row['akt']['d_diskon'] + $row['akt']['d_lain']);
        $this->assertSame([], ProfitLoss::report(ProfitLoss::filters(['tahun' => 1999]))['rows']);

        $this->assertContains('/report/profit-loss', array_column(\App\Support\Navigation::items(['report_profit_loss' => ['View']]), 'url'));
        $this->get('/report/profit-loss')->assertInertia(fn ($p) => $p->where('total.program', 1)->missing('rows.0.items'));
        $this->getJson('/report/profit-loss/'.$this->program6)->assertOk()->assertJsonPath('akt.biaya', 50000);
        $this->get('/report/profit-loss/'.$this->program6.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        if (class_exists(\ZipArchive::class)) {
            $xlsx = $this->get('/report/profit-loss/export')->assertOk()->getContent();
            $path = tempnam(sys_get_temp_dir(), 'pl');
            file_put_contents($path, $xlsx);
            $zip = new \ZipArchive;
            $zip->open($path);
            foreach (['xl/styles.xml', 'xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml', 'xl/worksheets/sheet3.xml'] as $part) {
                $this->assertNotFalse(simplexml_load_string($zip->getFromName($part)), $part);
            }
            $this->assertStringContainsString('<autoFilter ref="A5:AA', $zip->getFromName('xl/worksheets/sheet2.xml'));
            $zip->close();
            unlink($path);
        }
        $this->assertSame(1, DB::table('logs')->where('module', 'Report')->where('action', 'Cetak')->count());

        $this->login6($this->account('tanpa-hak'));
        $this->get('/report/profit-loss')->assertForbidden();
        $this->getJson('/report/profit-loss/'.$this->program6)->assertForbidden();
        $this->get('/report/profit-loss/export')->assertForbidden();
    }
}
