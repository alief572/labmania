<?php

namespace Tests\Feature\Sales;

use App\Support\Invoice;
use App\Support\Quotation;
use App\Support\Sales;
use App\Support\SalesOrder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

trait Phase4Scenarios
{
    private int $so;

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function seedPhase4(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 14)->startOfDay());
        $this->login($this->admin());
        $ids = $this->seedAttributes();
        $k = DB::table('paket_produk')->insertGetId(['nomor' => 'PC-4', 'judul' => 'Program Fase Empat', 'id_jenis_produk' => $ids['ms_jenis_produk'], 'id_jenis_bidang' => $ids['ms_jenis_bidang'], 'id_jenis_sertifikasi' => $ids['ms_jenis_sertifikasi'], 'id_varian_pelaksanaan' => $ids['ms_varian_pelaksanaan'], 'aktif' => 1]);
        $m = DB::table('master_program')->insertGetId(['nomor' => 'MP-4', 'id_paket_produk' => $k, 'status' => 'final', 'durasi_hari' => 2, 'target_peserta' => 10, 'harga_jual_peserta' => 1000000]);
        $tr = DB::table('ms_trainer')->insertGetId(['kode' => 'TR-4', 'nama' => 'Trainer Fase Empat', 'aktif' => 1]);
        $a = DB::table('ms_user_karyawan')->insertGetId(['kode' => 'USR-4', 'nama' => 'Asisten Fase Empat', 'aktif' => 1]);
        $p = DB::table('penjualan_program')->insertGetId(['nomor' => 'PJ-4', 'jenis' => 'public', 'id_master_program' => $m, 'id_trainer' => $tr, 'id_asisten' => $a, 'tgl_mulai' => '2026-12-20', 'tgl_selesai' => '2026-12-21', 'waktu' => '08.00–16.00', 'lokasi' => 'Bekasi', 'status' => 'final']);
        $q = DB::table('quotation')->insertGetId(['nomor' => 'LMI/QTN/11/26-001', 'tanggal' => '2026-11-13', 'berlaku_sampai' => '2026-12-31', 'id_penjualan' => $p, 'id_sales' => $a, 'tujuan' => 'personal', 'kepada_nama' => 'Penerima', 'alamat' => 'Alamat Uji', 'status' => 'deal', 'kuota_peserta' => 2, 'skema_harga' => 'peserta', 'harga_peserta' => 1000000, 'diskon' => 50000, 'biaya_lain' => 10000, 'is_ppn' => 1]);
        foreach (['Peserta Satu', 'Peserta Dua'] as $name) {
            DB::table('quotation_peserta')->insert(['id_quotation' => $q, 'nama' => $name, 'status' => 'deal', 'sumber' => 'link', 'nik' => '3275000000000001']);
        }
        $this->so = DB::table('sales_order')->insertGetId(['nomor' => 'LMI/SO/11/26-001', 'id_quotation' => $q, 'id_penjualan' => $p, 'tanggal' => '2026-11-13', 'status' => 'open']);
        foreach (['1102-01-01', '2104-01-07', '4101-01-03', '4101-01-02', 'WAPU-UM', 'WAPU-HT'] as $i => $number) {
            DB::table('coa_master')->insert(['id' => 800 + $i, 'no_perkiraan' => $number, 'nama' => 'Akun uji '.$number, 'level' => '5']);
        }
    }

    private function invoiceInput(array $over = []): array
    {
        $tanggal = Carbon::parse($over['tanggal'] ?? '2026-11-14');
        $termin = $over['termin_ke'] ?? null;
        // Perlakuan PPN hanya dibaca dari Master Company; isian ini menyetel masternya.
        if (isset($over['perlakuan_ppn'])) {
            DB::table('master_customer')->update(['perlakuan_ppn' => $over['perlakuan_ppn']]);
        }
        unset($over['perlakuan_ppn']);
        // Kirim ulang membawa nomor invoice aktif yang sama; invoice baru memakai nomor contoh berurutan.
        $aktif = DB::table('invoice')->where('status', 'invoiced')->when($termin, fn ($q) => $q->where('termin_ke', $termin))->value('nomor');

        return $over + ['id_sales_order' => $this->so, 'tanggal' => '2026-11-14', 'no_faktur' => 'FAKTUR-UJI'.$termin, 'coa_penjualan' => 802,
            'tgl_jatuh_tempo' => $over['tanggal'] ?? '2026-11-14', 'nomor' => $aktif ?: 'LM-I/AM/INV/'.$tanggal->format('m/y').'-'.str_pad((string) (DB::table('invoice')->count() + 1), 3, '0', STR_PAD_LEFT),
            'pembeli' => ['nama' => 'Pembeli Uji', 'alamat' => 'Alamat NPWP Uji', 'nomor' => DB::table('quotation')->value('tujuan') === 'company' ? '012345678901000' : '3275000000000001']];
    }

    public function test_ready_invoice_server_values_replay_and_snapshot(): void
    {
        $this->post('/invoicing', $this->invoiceInput())->assertSessionHasErrors('invoice');
        $this->post('/sales-order/'.$this->so.'/siap-invoice')->assertSessionHasNoErrors();
        $this->post('/sales-order/'.$this->so.'/siap-invoice')->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('logs')->where('action', 'Siap Invoice')->count());
        $this->post('/invoicing', $this->invoiceInput(['penjualan' => 1, 'piutang' => 1]))->assertSessionHasNoErrors();
        $i = DB::table('invoice')->first();
        $this->assertSame('LM-I/AM/INV/11/26-001', $i->nomor);
        $this->assertSame('1900000', (string) $i->penjualan);
        $this->assertSame('1741667', (string) $i->dpp);
        $this->assertSame('209000', (string) $i->ppn);
        $this->assertSame('2119000', (string) $i->piutang);
        $this->assertSame(2, DB::table('invoice_peserta')->count());
        $this->assertSame(3, DB::table('invoice_jurnal')->count());
        $this->post('/invoicing', $this->invoiceInput())->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('invoice')->count());
        $this->post('/invoicing', $this->invoiceInput(['no_faktur' => 'BERBEDA']))->assertSessionHasErrors('invoice');
        DB::table('quotation')->update(['harga_peserta' => 999]);
        DB::table('paket_produk')->update(['judul' => 'Master berubah']);
        $this->assertSame('Program Fase Empat · Workshop', json_decode(Invoice::row($i->id)->snapshot, true)['judul']);
        $this->assertSame('Invoiced', SalesOrder::detail(SalesOrder::row($this->so))['so']['status_tampil']);
        $this->assertSame('siap', SalesOrder::row($this->so)->status);
    }

    public function test_payment_is_full_once_and_closed_program_locks_mutations(): void
    {
        SalesOrder::ready($this->so);
        $id = Invoice::save($this->so, $this->invoiceInput());
        $payment = ['tanggal' => '2026-11-14', 'keterangan' => 'Transfer penuh'];
        $this->post('/invoicing/'.$id.'/pembayaran', $payment)->assertSessionHasNoErrors();
        $this->post('/invoicing/'.$id.'/pembayaran', $payment)->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('invoice_jurnal')->count());
        $this->assertSame(1, DB::table('logs')->where('action', 'Catat Lunas')->count());
        $this->post('/invoicing/'.$id.'/pembayaran', ['tanggal' => '2026-11-13'])->assertSessionHasErrors('invoice');
        $this->post('/invoicing/'.$id.'/pembayaran', ['tanggal' => '2026-11-15'])->assertSessionHasErrors('tanggal');
        DB::table('penjualan_program')->update(['closed_date' => now()]);
        $this->post('/sales-order/'.$this->so.'/siap-invoice')->assertSessionHasErrors('program');
        $this->post('/invoicing/'.$id.'/pembayaran', $payment)->assertSessionHasErrors('program');
    }

    public function test_billing_data_is_required_before_so_ready(): void
    {
        $url = '/sales-order/'.$this->so.'/siap-invoice';
        DB::table('quotation_peserta')->update(['nik' => null]);
        $this->post($url)->assertSessionHasErrors('data_tagihan');
        $this->assertSame('open', SalesOrder::row($this->so)->status);
        $this->assertSame(['NPWP atau NIK'], SalesOrder::detail(SalesOrder::row($this->so))['tagihan']['kurang']);

        // Tanpa PPN cukup Alamat.
        DB::table('quotation')->update(['is_ppn' => 0]);
        $this->assertSame([], SalesOrder::detail(SalesOrder::row($this->so))['tagihan']['kurang']);
        DB::table('quotation')->update(['is_ppn' => 1]);

        // Peserta pemesan di Master Peserta: NPWP cukup, Perlakuan PPN-nya dipakai invoice; nilai tidak sah menahan proses.
        $id = DB::table('ms_peserta')->insertGetId(['kode' => 'PS-9', 'nama' => 'Pemesan', 'npwp_instansi' => '012345678901000', 'ppn_perlakuan' => 'KB']);
        DB::table('quotation_peserta')->update(['id_peserta' => $id]);
        $this->post($url)->assertSessionHasNoErrors();
        $this->assertSame('KB', Invoice::source($this->so)['perlakuan_ppn']);
        DB::table('ms_peserta')->update(['ppn_perlakuan' => 'LAIN']);
        $this->assertSame(['Perlakuan PPN'], Invoice::source($this->so)['tagihan']['kurang']);
        $this->post('/invoicing', $this->invoiceInput() + ['perlakuan_ppn' => 'PKP'])->assertSessionHasErrors('invoice');
        $this->assertSame(0, DB::table('invoice')->count());
        // Kosong = PKP; peserta di bawah company mengikuti company.
        DB::table('ms_peserta')->update(['ppn_perlakuan' => null]);
        $this->assertSame('PKP', Invoice::source($this->so)['perlakuan_ppn']);
        DB::table('master_customer')->insert(['id_customer' => 'CO-IND', 'name_customer' => 'Induk', 'npwp' => '012345678901000', 'perlakuan_ppn' => 'WAPU']);
        DB::table('ms_peserta')->update(['id_customer' => 'CO-IND', 'ppn_perlakuan' => 'KB']);
        $this->assertSame('WAPU', Invoice::source($this->so)['perlakuan_ppn']);
        DB::table('master_customer')->where('id_customer', 'CO-IND')->update(['perlakuan_ppn' => null]);
        $this->assertSame([['Perlakuan PPN'], 'Master Company'], array_values(array_intersect_key(Invoice::source($this->so)['tagihan'], array_flip(['kurang', 'master']))));

        // Company: Alamat, NPWP, dan Perlakuan PPN; Add Invoicing memeriksa ulang.
        DB::table('master_customer')->insert(['id_customer' => 'CO-004', 'name_customer' => 'Company Uji Empat', 'npwp' => '123']);
        DB::table('quotation')->update(['id_customer' => 'CO-004', 'tujuan' => 'company']);
        $this->assertSame(['Alamat', 'NPWP', 'Perlakuan PPN'], SalesOrder::detail(SalesOrder::row($this->so))['tagihan']['kurang']);
        $this->post('/invoicing', $this->invoiceInput())->assertSessionHasErrors('invoice');
    }

    public function test_manual_number_and_optional_faktur(): void
    {
        SalesOrder::ready($this->so);
        $this->post('/invoicing', $this->invoiceInput(['nomor' => ' ']))->assertSessionHasErrors('nomor');
        $this->post('/invoicing', $this->invoiceInput(['nomor' => str_repeat('9', 51)]))->assertSessionHasErrors('nomor');
        $this->post('/invoicing', $this->invoiceInput(['tgl_jatuh_tempo' => '2026-11-13']))->assertSessionHasErrors('tgl_jatuh_tempo');
        $this->post('/invoicing', $this->invoiceInput(['no_faktur' => '', 'nomor' => ' 007/Inv-Pajak/XI/2026 ', 'tgl_jatuh_tempo' => '2026-12-14']))->assertSessionHasNoErrors();
        $i = DB::table('invoice')->first();
        $this->assertSame(['007/Inv-Pajak/XI/2026', '2026-12-14', null], [$i->nomor, $i->tgl_jatuh_tempo, $i->keterangan_tambahan]);
        $this->assertNull($i->no_faktur);

        $url = '/invoicing/'.$i->id.'/faktur';
        $this->post($url, ['no_faktur' => ''])->assertSessionHasErrors('no_faktur');
        $this->post($url, ['no_faktur' => 'FP-1'])->assertSessionHasNoErrors();
        $row = DB::table('invoice')->first();
        $this->assertSame(['FP-1', '2026-11-14'], [$row->no_faktur, substr($row->tgl_faktur, 0, 10)]);
        $this->post($url, ['no_faktur' => 'FP-2', 'tgl_faktur' => '2026-11-20'])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('logs')->where('action', 'Edit')->where('module', 'Invoice')->count());
        DB::table('penjualan_program')->update(['closed_date' => now()]);
        $this->post($url, ['no_faktur' => 'FP-3'])->assertSessionHasErrors('program');
    }

    public function test_kuitansi_number_is_assigned_once_per_month_series(): void
    {
        SalesOrder::ready($this->so);
        $id = Invoice::save($this->so, $this->invoiceInput());
        $this->assertNull(Invoice::row($id)->no_kuitansi);
        $this->get('/invoicing/'.$id.'/kuitansi')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('LM-I/AM/PAL/11/26-001', Invoice::row($id)->no_kuitansi);
        DB::table('invoice')->update(['tanggal_bayar' => '2026-12-02']);
        $this->get('/invoicing/'.$id.'/kuitansi')->assertOk();
        $this->assertSame('LM-I/AM/PAL/11/26-001', Invoice::row($id)->no_kuitansi);
        DB::table('invoice')->update(['status' => 'batal']);
        $this->get('/invoicing/'.$id.'/kuitansi')->assertSessionHasErrors('pdf');

        // Invoice kedua pada bulan bayar lain memulai seri bulan itu.
        DB::table('quotation')->update(['is_ppn' => 0]);
        $kedua = Invoice::save($this->so, $this->invoiceInput(['no_faktur' => null]));
        DB::table('invoice')->where('id', $kedua)->update(['tanggal_bayar' => '2026-12-02']);
        $this->get('/invoicing/'.$kedua.'/kuitansi')->assertOk();
        $this->get('/invoicing/'.$kedua.'/pdf')->assertOk();
        $this->assertSame('LM-I/AM/PAL/12/26-001', Invoice::row($kedua)->no_kuitansi);
    }

    public function test_tax_matrix_requires_real_configuration_and_chosen_treatment(): void
    {
        DB::table('master_customer')->insert(['id_customer' => 'CO-004', 'name_customer' => 'Company Uji Empat', 'address_office' => 'Jl. Uji 4', 'npwp' => '012345678901000']);
        DB::table('quotation')->update(['id_customer' => 'CO-004', 'tujuan' => 'company']);
        $this->post('/sales-order/'.$this->so.'/siap-invoice')->assertSessionHasErrors('data_tagihan');
        DB::table('master_customer')->update(['perlakuan_ppn' => 'PKP']);
        SalesOrder::ready($this->so);
        DB::table('master_customer')->update(['perlakuan_ppn' => null]);
        $this->post('/invoicing', $this->invoiceInput())->assertSessionHasErrors('invoice');
        // IVC-FR-04 [KRL-11]: NPWP juga wajib; halaman Add Invoicing ikut ditolak.
        DB::table('master_customer')->update(['npwp' => null]);
        $this->post('/invoicing', $this->invoiceInput(['perlakuan_ppn' => 'WAPU']))->assertSessionHasErrors('invoice');
        $this->get('/invoicing/create?id_sales_order='.$this->so)->assertSessionHasErrors('invoice');
        DB::table('master_customer')->update(['npwp' => '012345678901000']);
        $this->post('/invoicing', $this->invoiceInput(['perlakuan_ppn' => 'WAPU']))->assertSessionHasErrors('coa_penjualan');
        $this->assertSame(0, DB::table('invoice')->count());
        config(['labmania.invoice.coa.uang_muka_wapu.id' => 804, 'labmania.invoice.coa.hutang_wapu.id' => 805]);
        $id = Invoice::save($this->so, $this->invoiceInput(['perlakuan_ppn' => 'WAPU']));
        $i = Invoice::row($id);
        $this->assertSame('1910000', (string) $i->piutang);
        $this->assertSame(4, DB::table('invoice_jurnal')->count());
        $setor = ['tanggal' => '2026-11-14', 'nomor' => 'NTPN-UJI'];
        $this->post('/invoicing/'.$id.'/bukti-setor', $setor)->assertSessionHasNoErrors();
        $this->post('/invoicing/'.$id.'/bukti-setor', $setor)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('invoice_bukti_setor')->count());
        $this->assertSame(6, DB::table('invoice_jurnal')->count());
        $reverse = DB::table('invoice_jurnal')->where('jenis', 'bukti_setor')->orderBy('urutan')->get();
        $this->assertSame(805, (int) $reverse[0]->coa);
        $this->assertSame(804, (int) $reverse[1]->coa);
        $this->assertEquals($reverse->sum('debit'), $reverse->sum('credit'));
        $this->post('/invoicing/'.$id.'/bukti-setor', ['tanggal' => '2026-11-13'])->assertSessionHasErrors('invoice');
        DB::table('invoice')->update(['status' => 'batal']);
        $id = Invoice::save($this->so, $this->invoiceInput(['perlakuan_ppn' => 'KB']));
        $this->assertSame('1910000', (string) Invoice::row($id)->piutang);
        $this->assertSame(2, DB::table('invoice_jurnal')->where('id_invoice', $id)->count());
        $this->post('/invoicing/'.$id.'/bukti-setor', $setor)->assertSessionHasErrors('invoice');
        DB::table('invoice')->where('id', $id)->update(['status' => 'batal']);
        DB::table('quotation')->update(['is_ppn' => 0]);
        $id = Invoice::save($this->so, $this->invoiceInput(['no_faktur' => null]));
        $this->assertSame('0', (string) Invoice::row($id)->ppn);
        $this->assertNull(Invoice::row($id)->no_faktur);
    }

    public function test_invoice_company_non_pkp_tanpa_ppn_dan_jurnal_dua_baris(): void
    {
        DB::table('master_customer')->insert(['id_customer' => 'CO-NP', 'name_customer' => 'Company Non PKP', 'address_office' => 'Jl. Uji', 'npwp' => '012345678901000', 'perlakuan_ppn' => 'NONPKP']);
        DB::table('quotation')->update(['id_customer' => 'CO-NP', 'tujuan' => 'company', 'ppn_persen' => Invoice::ppnPersen('CO-NP', null)]);
        $this->post('/sales-order/'.$this->so.'/siap-invoice')->assertSessionHasNoErrors();

        $i = Invoice::row(Invoice::save($this->so, $this->invoiceInput()));
        $this->assertSame(['NONPKP', 0], [$i->perlakuan_ppn, (int) $i->ppn]);
        $this->assertGreaterThan(0, (int) $i->dpp);
        $this->assertEquals((int) $i->penjualan + (int) $i->biaya_lain, (int) $i->total_tagihan);
        $this->assertSame((int) Quotation::calculate(Quotation::row($i->id_quotation), 2)['grand_total'], (int) $i->total_tagihan);
        $journals = DB::table('invoice_jurnal')->where('id_invoice', $i->id)->get();
        $this->assertCount(2, $journals);
        $this->assertStringEndsWith(' - Non PKP', $journals->first()->deskripsi);
        $this->get('/invoicing/'.$i->id.'/pdf')->assertOk();
    }

    public function test_historical_wapu_uses_snapshot_when_master_source_changes(): void
    {
        DB::table('master_customer')->insert(['id_customer' => 'CO-HIST', 'name_customer' => 'Company Historis', 'address_office' => 'Jl. Historis', 'npwp' => '012345678901000', 'perlakuan_ppn' => 'WAPU']);
        DB::table('quotation')->update(['id_customer' => 'CO-HIST', 'tujuan' => 'company']);
        SalesOrder::ready($this->so);
        config(['labmania.invoice.coa.uang_muka_wapu.id' => 804, 'labmania.invoice.coa.hutang_wapu.id' => 805]);
        $id = Invoice::save($this->so, $this->invoiceInput(['perlakuan_ppn' => 'WAPU']));
        $before = DB::table('invoice_jurnal')->where('id_invoice', $id)->orderBy('urutan')->get()->toArray();
        // No GL connection exists here: historical reversal must not resolve its old IDs again.
        config(['labmania.coa_connection' => 'missing_gl_history_test']);
        $this->post('/invoicing/'.$id.'/bukti-setor', ['tanggal' => '2026-11-14', 'nomor' => 'NTPN-HIST'])->assertSessionHasNoErrors();
        $after = DB::table('invoice_jurnal')->where('id_invoice', $id)->where('jenis', 'invoice')->orderBy('urutan')->get()->toArray();
        $this->assertEquals($before, $after);
        $reverse = DB::table('invoice_jurnal')->where('jenis', 'bukti_setor')->orderBy('urutan')->get();
        $this->assertSame(805, (int) $reverse[0]->coa);
        $this->assertSame('WAPU-HT', $reverse[0]->no_coa);
        $this->assertSame(804, (int) $reverse[1]->coa);
        $this->assertSame('WAPU-UM', $reverse[1]->no_coa);
    }

    public function test_nomor_unik_tanpa_membedakan_huruf_dan_keterangan_tambahan(): void
    {
        SalesOrder::ready($this->so);
        $id = Invoice::save($this->so, $this->invoiceInput(['nomor' => 'INV/a-1']));
        DB::table('invoice')->where('id', $id)->update(['status' => 'batal']);
        $this->post('/invoicing', $this->invoiceInput(['nomor' => 'inv/A-1 ']))->assertSessionHasErrors('nomor');
        $id = Invoice::save($this->so, $this->invoiceInput(['nomor' => 'INV/a-2', 'keterangan_tambahan' => ' PO/2026/1 ']));
        $jurnal = DB::table('invoice_jurnal')->where('id_invoice', $id)->get();
        $this->assertSame('PO/2026/1', Invoice::row($id)->keterangan_tambahan);

        $url = '/invoicing/'.$id.'/keterangan';
        $this->post($url, ['keterangan_tambahan' => str_repeat('x', 501)])->assertSessionHasErrors('keterangan_tambahan');
        $this->post($url, ['keterangan_tambahan' => 'PO/2026/2'])->assertSessionHasNoErrors();
        $this->post($url, ['keterangan_tambahan' => 'PO/2026/2'])->assertSessionHasNoErrors();
        $log = DB::table('logs')->where('description', 'like', 'Keterangan tambahan%')->get();
        $this->assertCount(1, $log);
        $data = json_decode($log[0]->data, true);
        $this->assertSame(['PO/2026/1', 'PO/2026/2'], [$data['old']['keterangan_tambahan'], $data['new']['keterangan_tambahan']]);
        $this->assertEquals($jurnal, DB::table('invoice_jurnal')->where('id_invoice', $id)->get());
        $this->post($url, ['keterangan_tambahan' => ''])->assertSessionHasNoErrors();
        $this->assertNull(Invoice::row($id)->keterangan_tambahan);

        DB::table('penjualan_program')->update(['closed_date' => now()]);
        $this->post($url, ['keterangan_tambahan' => 'x'])->assertSessionHasErrors('program');
        DB::table('penjualan_program')->update(['closed_date' => null]);
        DB::table('invoice')->where('id', $id)->update(['status' => 'batal']);
        $this->post($url, ['keterangan_tambahan' => 'x'])->assertSessionHasErrors('keterangan_tambahan');
    }

    public function test_data_pembeli_dari_master_diedit_dan_master_ikut_diperbarui(): void
    {
        DB::table('master_customer')->insert(['id_customer' => 'CO-004', 'name_customer' => 'Company Uji Empat', 'address_office' => 'Jl. Uji 4', 'npwp' => '01.234.567.8-901.000', 'perlakuan_ppn' => 'PKP']);
        DB::table('quotation')->update(['id_customer' => 'CO-004', 'tujuan' => 'company']);
        SalesOrder::ready($this->so);
        $asal = Invoice::source($this->so)['tagihan']['pembeli'];
        $this->assertSame(['', '', 'NPWP'], [$asal['nama'], $asal['alamat'], $asal['jenis']]);
        $this->post('/invoicing', $this->invoiceInput(['pembeli' => ['nama' => '', 'alamat' => '', 'nomor' => '123']]))->assertSessionHasErrors(['pembeli.nama', 'pembeli.alamat', 'pembeli.nomor']);
        $this->assertNull(DB::table('master_customer')->value('vat_name'));
        $this->post('/invoicing', $this->invoiceInput(['pembeli' => ['nama' => 'PT NPWP', 'alamat' => 'Jl. NPWP', 'nomor' => '012345678901000']]))->assertSessionHasNoErrors();
        $co = DB::table('master_customer')->first();
        // NPWP hanya beda penulisan, jadi tidak dianggap berubah.
        $this->assertSame(['PT NPWP', 'Jl. NPWP', '01.234.567.8-901.000', 'Jl. Uji 4'], [$co->vat_name, $co->npwp_address, $co->npwp, $co->address_office]);
        $this->assertSame(1, DB::table('logs')->where('module', 'Master Company')->where('ref_no', 'CO-004')->count());
        $id = DB::table('invoice')->value('id');
        DB::table('master_customer')->update(['vat_name' => 'PT Berubah']);
        $this->assertSame(['nama' => 'PT NPWP', 'alamat' => 'Jl. NPWP', 'jenis' => 'NPWP', 'nomor' => '012345678901000'], json_decode(Invoice::row($id)->snapshot, true)['pembeli']);

        // Personal: nama terkunci, alamat dan NIK memperbarui Master Peserta.
        DB::table('invoice')->update(['status' => 'batal']);
        $ps = DB::table('ms_peserta')->insertGetId(['kode' => 'PS-8', 'nama' => 'Pemesan Asli', 'alamat' => 'Lama', 'nik' => '3275000000000001']);
        DB::table('quotation')->update(['id_customer' => null, 'tujuan' => 'personal']);
        DB::table('quotation_peserta')->update(['id_peserta' => $ps]);
        $id = Invoice::save($this->so, $this->invoiceInput(['nomor' => 'P-1', 'pembeli' => ['nama' => 'Diubah', 'alamat' => 'Baru', 'nomor' => '3275000000000002']]));
        $row = DB::table('ms_peserta')->where('id', $ps)->first();
        $this->assertSame(['Pemesan Asli', 'Baru', '3275000000000002'], [$row->nama, $row->alamat, $row->nik]);
        $this->assertSame('Pemesan Asli', json_decode(Invoice::row($id)->snapshot, true)['pembeli']['nama']);

        // Peserta di bawah company mengikuti Master Company.
        DB::table('ms_peserta')->where('id', $ps)->update(['id_customer' => 'CO-004', 'nik' => null]);
        $asal = Invoice::source($this->so)['tagihan'];
        $this->assertSame([[], 'PT Berubah', 'CO-004', 'NPWP'], [$asal['kurang'], $asal['pembeli']['nama'], $asal['pembeli']['id_customer'], $asal['pembeli']['jenis']]);
    }

    public function test_cetak_memakai_jatuh_tempo_subjek_nomor_keterangan_dan_ttd_pembuat(): void
    {
        SalesOrder::ready($this->so);
        $id = Invoice::save($this->so, $this->invoiceInput(['nomor' => 'LMI-77', 'tgl_jatuh_tempo' => '2026-12-25', 'keterangan_tambahan' => 'PO <b>1</b>']));
        $user = DB::table('invoice')->value('created_by');
        $pembuat = Invoice::pembuat(Invoice::row($id));
        $this->assertSame([DB::table('users')->where('id_user', $user)->value('nm_lengkap'), null], [$pembuat['nama'], $pembuat['ttd']]);
        DB::table('ms_user_karyawan')->insert(['kode' => 'USR-9', 'nama' => 'Pembuat Invoice', 'id_user' => $user, 'aktif' => 1]);
        $this->assertSame('Pembuat Invoice', Invoice::pembuat(Invoice::row($id))['nama']);
        foreach ([1 => '25 Des 2026', 0 => '25 Desember 2026'] as $ppn => $tempo) {
            $i = Invoice::row($id);
            $s = json_decode($i->snapshot, true);
            $s['quotation']['is_ppn'] = $ppn;
            $html = view('pdf.invoice', ['invoice' => $i, 'snapshot' => $s, 'issuer' => config('labmania.invoice.print'), 'pembuat' => ['nama' => 'Pembuat Invoice', 'ttd' => 'data:image/png;base64,AA==']])->render();
            foreach ([$tempo, 'Bukti Pembayaran – LMI-77', 'PO &lt;b&gt;1&lt;/b&gt;', 'Pembuat Invoice', 'data:image/png;base64,AA==', 'LMI/QTN/11/26-001', 'LMI/SO/11/26-001'] as $teks) {
                $this->assertStringContainsString($teks, $html);
            }
            $this->assertStringNotContainsString('Meterai', $html);
        }
    }

    public function test_catatan_request_invoice_versi_komentar_dan_penanda_per_user(): void
    {
        $this->travel(8)->hours();
        config(['labmania.document_root' => $root = storage_path('framework/testing/so-catatan-'.bin2hex(random_bytes(6)))]);
        $sales = \App\Models\User::findOrFail(DB::table('users')->value('id_user'));
        $finance = $this->admin();
        $url = '/sales-order/'.$this->so;
        $tanda = fn () => \App\Support\SalesOrderCatatan::penanda([$this->so])[$this->so] ?? null;
        try {
            $this->login($sales);
            $this->post($url.'/catatan', ['catatan' => ' '])->assertSessionHasErrors('catatan');
            $this->post($url.'/catatan', ['catatan' => str_repeat('x', 1001)])->assertSessionHasErrors('catatan');
            // Catatan ikut popup Siap dibuatkan invoice.
            $this->post($url.'/siap-invoice', ['catatan' => 'Minta backdate'])->assertSessionHasNoErrors();
            $this->assertSame('siap', SalesOrder::row($this->so)->status);
            $this->assertNull($tanda(), 'Penulis tidak melihat penanda miliknya sendiri.');

            $this->login($finance);
            $this->assertSame('Catatan baru', $tanda());
            $this->getJson('/sales-order/program/'.SalesOrder::row($this->so)->id_penjualan.'/data')->assertOk()->assertJsonPath('data.0.penanda', 'Catatan baru');
            $this->getJson('/invoicing/data')->assertOk()->assertJsonPath('data.0.penanda', 'Catatan baru');
            $this->getJson('/sales-order/data')->assertOk()->assertJsonPath('data.0.penanda', 1);
            $this->travel(1)->minutes();
            $this->get($url)->assertInertia(fn ($p) => $p->where('catatan.versi.0.teks', 'Minta backdate')->where('catatan.bisa', true));
            $this->assertNull($tanda());
            $this->post($url.'/komentar', ['komentar' => 'Butuh PO', 'file' => \Illuminate\Http\UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('file');
            $this->post($url.'/komentar', ['komentar' => 'Butuh PO', 'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('po.pdf', '%PDF-1.4 uji')])->assertSessionHasNoErrors();
            $dokumen = '/documents/so_komentar/'.DB::table('sales_order_komentar')->value('id');
            $this->get($dokumen)->assertOk();

            $this->travel(1)->minutes();
            $this->login($sales);
            $this->assertSame('1 komentar baru', $tanda());
            $this->post($url.'/catatan', ['catatan' => 'Minta backdate 30-11'])->assertSessionHasNoErrors();
            $this->post($url.'/catatan', ['catatan' => 'Minta backdate 30-11'])->assertSessionHasNoErrors();
            $this->assertSame(['Minta backdate', 'Minta backdate 30-11'], DB::table('sales_order_catatan')->orderBy('id')->pluck('catatan')->all());
            $this->travel(1)->minutes();
            $this->login($finance);
            $this->assertSame('Catatan diubah', $tanda());
            // Membuka Add Invoicing juga menandai sudah dibaca.
            $this->get('/invoicing/create?id_sales_order='.$this->so)->assertInertia(fn ($p) => $p->has('catatan.versi', 2)->has('catatan.komentar', 1));
            $this->assertNull($tanda());
            $id = Invoice::save($this->so, $this->invoiceInput());
            $this->get('/invoicing/'.$id)->assertInertia(fn ($p) => $p->has('catatan.versi', 2));

            // Tanpa hak Sales Order maupun Invoicing: ditolak, termasuk lampiran.
            $luar = \App\Models\User::forceCreate(['username' => 'luar_uji', 'nm_lengkap' => 'Luar Uji', 'password' => 'x', 'st_aktif' => 1, 'deleted' => 0]);
            $this->login($luar);
            $this->post($url.'/catatan', ['catatan' => 'x'])->assertForbidden();
            $this->post($url.'/komentar', ['komentar' => 'x'])->assertForbidden();
            $this->get($dokumen)->assertForbidden();

            $this->login($sales);
            DB::table('sales_order')->update(['status' => 'batal']);
            $this->post($url.'/catatan', ['catatan' => 'x'])->assertSessionHasErrors('catatan');
            $this->post($url.'/komentar', ['komentar' => 'x'])->assertSessionHasErrors('komentar');
            DB::table('sales_order')->update(['status' => 'open']);
            DB::table('quotation')->update(['is_gratis' => 1]);
            $this->post($url.'/catatan', ['catatan' => 'x'])->assertSessionHasErrors('catatan');
            $this->get($url)->assertInertia(fn ($p) => $p->where('catatan', null));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_so_gratis_tidak_masuk_uninvoiced(): void
    {
        SalesOrder::ready($this->so);
        $this->assertSame(1, Invoice::uninvoiced()->count());
        $jumlah = fn (int $n) => $this->get('/invoicing')->assertInertia(fn ($p) => $p->where('counts.uninvoiced', $n)->where('rows.total', $n));
        $jumlah(1);
        foreach (['quotation', 'penjualan_program'] as $table) {
            DB::table($table)->update(['is_gratis' => 1]);
            $this->assertSame(0, Invoice::uninvoiced()->count(), $table);
            $jumlah(0);
            DB::table($table)->update(['is_gratis' => 0]);
        }
        $jumlah(1);
    }

    public function test_account_ambiguity_invalid_ids_and_missing_faktur_are_rejected(): void
    {
        SalesOrder::ready($this->so);
        $this->post('/invoicing', $this->invoiceInput(['coa_penjualan' => 999999]))->assertSessionHasErrors('coa_penjualan');
        DB::table('coa_master')->insert(['no_perkiraan' => '1102-01-01', 'nama' => 'Piutang cabang lain', 'kdcab' => 'UJI', 'level' => '5']);
        $this->post('/invoicing', $this->invoiceInput())->assertSessionHasErrors('coa_penjualan');
        config(['labmania.invoice.coa.piutang.id' => 800]);
        $this->post('/invoicing', $this->invoiceInput())->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('invoice')->count());
    }

    public function test_invoice_and_journal_are_atomic_when_audit_fails(): void
    {
        SalesOrder::ready($this->so);
        $this->app['auth']->logout();
        try {
            Invoice::save($this->so, $this->invoiceInput());
            $this->fail('Audit internal tanpa akun lolos.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('Audit internal', $e->getMessage());
        }
        $this->assertSame(0, DB::table('invoice')->count());
        $this->assertSame(0, DB::table('invoice_peserta')->count());
        $this->assertSame(0, DB::table('invoice_jurnal')->count());
    }

    public function test_unique_active_invoice_constraint_preserves_cancelled_history(): void
    {
        SalesOrder::ready($this->so);
        $id = Invoice::save($this->so, $this->invoiceInput());
        $copy = (array) Invoice::row($id);
        unset($copy['id'], $copy['so_aktif']);
        $copy['nomor'] = 'LMI/INV/11/26-999';
        try {
            DB::table('invoice')->insert($copy);
            $this->fail('Invoice aktif ganda lolos.');
        } catch (QueryException $e) {
            $this->assertContains($e->errorInfo[1], [19, 1062]);
        }
        DB::table('invoice')->where('id', $id)->update(['status' => 'batal']);
        $new = Invoice::save($this->so, $this->invoiceInput());
        $this->assertNotSame($id, $new);
        $this->assertSame(2, DB::table('invoice')->count());
        $this->assertSame(1, DB::table('invoice')->whereNotNull('so_aktif')->count());
    }

    public function test_permissions_authentication_and_parent_document_boundary(): void
    {
        $root = storage_path('framework/testing/phase4-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($root.'/uploads/quotation_dokumen');
        File::put($root.'/uploads/quotation_dokumen/uji.txt', 'Dokumen Uji');
        config(['labmania.document_root' => $root, 'labmania.legacy_document_root' => null]);
        $quote = SalesOrder::row($this->so)->id_quotation;
        $doc = DB::table('quotation_dokumen')->insertGetId(['id_quotation' => $quote, 'nama_file' => 'uji.txt', 'path_file' => 'uploads/quotation_dokumen/uji.txt', 'tipe_file' => 'pdf', 'ukuran_byte' => 11]);
        $other = DB::table('quotation_dokumen')->insertGetId(['id_quotation' => $quote + 999, 'nama_file' => 'uji.txt', 'path_file' => 'uploads/quotation_dokumen/uji.txt', 'tipe_file' => 'pdf', 'ukuran_byte' => 11]);
        try {
            $user = $this->account('finance4');
            $this->login($user);
            $this->get('/sales-order')->assertForbidden();
            $this->post('/sales-order/'.$this->so.'/siap-invoice')->assertForbidden();
            $this->get('/invoicing')->assertForbidden();
            $this->getJson('/invoicing/1?modal=1')->assertForbidden();
            foreach (['sales_order', 'invoicing'] as $menu) {
                DB::table('ms_user_akses')->insert(['id_user' => $user->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => 'lihat']);
            }
            $this->get('/sales-order')->assertOk();
            $this->get('/sales-order/'.$this->so)->assertOk();
            $this->get('/sales-order/'.$this->so.'/documents/quotation/'.$doc)->assertOk();
            $this->get('/documents/quotation/'.$doc)->assertForbidden();
            $this->get('/sales-order/'.$this->so.'/documents/quotation/'.$other)->assertNotFound();
            $this->get('/sales-order/'.$this->so.'/documents/trainer/'.$doc)->assertNotFound();
            DB::table('quotation_dokumen')->where('id', $doc)->update(['path_file' => 'uploads/quotation_dokumen/../../.env']);
            $this->get('/sales-order/'.$this->so.'/documents/quotation/'.$doc)->assertNotFound();
            $this->post('/invoicing', $this->invoiceInput())->assertForbidden();
            $this->post('/invoicing/1/pembayaran', ['tanggal' => '2026-11-14'])->assertForbidden();
            $this->post('/invoicing/1/bukti-setor', ['tanggal' => '2026-11-14'])->assertForbidden();
            $this->app['auth']->logout();
            $this->get('/sales-order')->assertRedirect('/login');
            $this->get('/invoicing')->assertRedirect('/login');
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_lists_filters_excel_and_configuration_block_official_print(): void
    {
        $this->get('/sales-order?jenis=public&tahun=2026&bulan=12&q=Program')->assertInertia(fn ($p) => $p->where('rows.total', 1)->where('rows.data.0.jumlah_so', 1));
        $this->get('/sales-order?tahun=2025')->assertInertia(fn ($p) => $p->where('rows.total', 0));
        $this->get('/sales-order/program/'.SalesOrder::row($this->so)->id_penjualan)->assertOk();
        SalesOrder::ready($this->so);
        $this->get('/invoicing')->assertInertia(fn ($p) => $p->where('rows.total', 1)->where('years.0', 2026)->where('programs.0.nomor', 'PJ-4'));
        $this->getJson('/invoicing/data?order[0][column]=1&order[0][dir]=asc')->assertOk()->assertJsonPath('data.0.tujuan', 'personal')->assertJsonPath('data.0.tgl_mulai', '2026-12-20')->assertJsonStructure(['data' => [['perlakuan_ppn', 'tanggal', 'tanggal_quotation', 'kepada_nama']]]);
        $this->get('/invoicing/create?id_sales_order='.$this->so)->assertInertia(fn ($p) => $p->where('source.perlakuan_ppn', 'PKP')->has('journal', 3)->where('configurationErrors', []));
        $id = Invoice::save($this->so, $this->invoiceInput());
        $this->get('/invoicing')->assertInertia(fn ($p) => $p->where('rows.total', 0));
        $this->get('/invoicing?tab=invoiced&jenis=public&tahun=2026&q=Fase')->assertInertia(fn ($p) => $p->where('rows.total', 1));
        $this->get('/invoicing/'.$id)->assertOk();
        $this->getJson('/invoicing/'.$id.'?modal=1')->assertOk()->assertJsonPath('invoice.id', $id)->assertJsonPath('canManage', true)->assertJsonStructure(['snapshot', 'journal', 'today']);
        $this->getJson('/invoicing/data?tab=invoiced')->assertOk()->assertJsonPath('data.0.canManage', true)->assertJsonPath('data.0.tujuan', 'personal')->assertJsonStructure(['data' => [['tanggal_so', 'tanggal_quotation', 'kepada_nama']]])->assertJsonMissingPath('data.0.snapshot');
        // Default template Finance terisi; konfigurasi yang sengaja dikosongkan tetap menolak cetak.
        config(['labmania.invoice.print.rekening' => '']);
        $this->get('/invoicing/'.$id.'/pdf')->assertSessionHasErrors('pdf');
        $snapshot = json_decode(Invoice::row($id)->snapshot, true, 512, JSON_THROW_ON_ERROR);
        $snapshot['quotation']['kepada_nama'] = '=HYPERLINK("https://example.invalid")';
        DB::table('invoice')->where('id', $id)->update(['snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
        $excel = $this->get('/invoicing/excel?tab=invoiced&q=Fase')->assertOk();
        $this->assertStringContainsString('ss:Type="String"', $excel->getContent());
        $this->assertStringContainsString('=HYPERLINK', $excel->getContent());
        $this->assertStringContainsString('LM-I/AM/INV/11/26-001', $excel->getContent());
        $xml = simplexml_load_string($excel->getContent());
        $this->assertNotFalse($xml);
        $empty = $this->get('/invoicing/excel?tab=invoiced&jenis=b2b')->assertOk();
        $this->assertStringNotContainsString('LM-I/AM/INV/11/26-001', $empty->getContent());
    }

    public function test_b2b_allin_additional_deal_participants_and_month_numbering(): void
    {
        DB::table('master_customer')->insert(['id_customer' => 'CO-004', 'name_customer' => 'Company B2B', 'address_office' => 'Jl. B2B', 'npwp' => '012345678901000', 'perlakuan_ppn' => 'PKP']);
        DB::table('penjualan_program')->update(['jenis' => 'b2b', 'id_customer' => 'CO-004']);
        DB::table('quotation')->update(['tujuan' => 'company', 'id_customer' => 'CO-004', 'skema_harga' => 'allin', 'harga_allin' => 20000000, 'diskon' => 500000, 'paket_maks_peserta' => 25, 'tambahan_per_peserta' => 300000]);
        for ($n = 3; $n <= 27; $n++) {
            DB::table('quotation_peserta')->insert(['id_quotation' => SalesOrder::row($this->so)->id_quotation, 'nama' => 'Peserta '.$n, 'status' => $n === 27 ? 'batal' : 'deal', 'sumber' => 'company']);
        }
        SalesOrder::ready($this->so);
        $id = Invoice::save($this->so, $this->invoiceInput(['tanggal' => '2026-12-01', 'coa_penjualan' => 803]));
        $i = Invoice::row($id);
        $this->assertSame('19800000', (string) $i->penjualan);
        $this->assertSame(26, DB::table('invoice_peserta')->count());
        $this->assertEquals($i->penjualan, DB::table('invoice_peserta')->sum('nominal'));
        $this->assertSame(1, DB::table('invoice')->count());
        $this->assertStringNotContainsString('Peserta 27', $i->snapshot);
    }

    public function test_assignment_snapshot_is_historical_and_missing_snapshot_requires_reconciliation(): void
    {
        $p = Sales::program(SalesOrder::row($this->so)->id_penjualan);
        $id = DB::table('surat_kerja_trainer')->insertGetId(['nomor' => 'SKT-2611-001', 'id_penjualan' => $p->id, 'id_trainer' => $p->id_trainer, 'id_asisten' => $p->id_asisten, 'tanggal' => '2026-11-13', 'status' => 'berlaku']);
        $this->get('/surat-kerja-trainer/'.$id)->assertSessionHasErrors('surat');
        DB::table('surat_kerja_trainer')->where('id', $id)->update(['snapshot' => json_encode(SalesOrder::programSnapshot($p), JSON_THROW_ON_ERROR)]);
        DB::table('ms_trainer')->update(['nama' => 'Master trainer berubah']);
        DB::table('penjualan_program')->update(['tgl_mulai' => '2027-01-01']);
        $data = SalesOrder::assignment($id);
        $this->assertSame('Trainer Fase Empat', $data['trainer']['nama']);
        $this->assertSame('2026-12-20', $data['program']['tgl_mulai']);
        $this->get('/surat-kerja-trainer/'.$id)->assertOk();
        $this->get('/sales-order?tab=surat')->assertInertia(fn ($p) => $p->where('rows.total', 1));
    }

    public function test_pdf_documents_render_from_historical_snapshots_and_real_print_gate(): void
    {
        config(['labmania.invoice.print' => ['bank' => 'BANK UJI SINTETIS', 'rekening' => '1234567890', 'atas_nama' => 'PT LabMania Indonesia Jaya', 'penanda_tangan' => 'Penanda Tangan Uji', 'jabatan' => 'Finance Uji', 'kota' => 'Bekasi', 'kode_dokumen' => 'FR/LMI-FN-01/01']]);
        config(['labmania.invoice.coa.uang_muka_wapu.id' => 804, 'labmania.invoice.coa.hutang_wapu.id' => 805]);
        $write = function (string $name, $response) {
            $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $response->getContent());
            $folder = getenv('VERIFY_PHASE4_PDF_DIR');
            if ($folder) {
                $base = realpath(base_path('.artifacts/fase4_sales_order_invoice'));
                $target = realpath($folder);
                $this->assertNotFalse($target);
                $this->assertStringStartsWith($base.DIRECTORY_SEPARATOR, $target);
                $file = fopen($target.DIRECTORY_SEPARATOR.$name.'.pdf', 'xb');
                fwrite($file, $response->getContent());
                fclose($file);
            }
        };
        $write('sales-order-public', $this->get('/sales-order/'.$this->so.'/pdf'));
        $p = Sales::program(SalesOrder::row($this->so)->id_penjualan);
        $sid = DB::table('surat_kerja_trainer')->insertGetId(['nomor' => 'SKT-2611-001', 'id_penjualan' => $p->id, 'id_trainer' => $p->id_trainer, 'id_asisten' => $p->id_asisten, 'tanggal' => '2026-11-13', 'status' => 'berlaku', 'snapshot' => json_encode(SalesOrder::programSnapshot($p), JSON_THROW_ON_ERROR)]);
        $write('surat-tugas', $this->get('/surat-kerja-trainer/'.$sid.'/pdf'));
        DB::table('surat_kerja_trainer')->where('id', $sid)->update(['status' => 'diganti']);
        $write('surat-tugas-diganti', $this->get('/surat-kerja-trainer/'.$sid.'/pdf'));
        SalesOrder::ready($this->so);
        $id = Invoice::save($this->so, $this->invoiceInput());
        DB::table('paket_produk')->update(['judul' => 'Master judul berubah setelah Invoice']);
        $write('invoice-pkp', $this->get('/invoicing/'.$id.'/pdf'));
        $write('kuitansi-pkp', $this->get('/invoicing/'.$id.'/kuitansi'));
        $this->assertSame('2026-11-13', SalesOrder::row($this->so)->tanggal);
        DB::table('master_customer')->insert(['id_customer' => 'CO-004', 'name_customer' => 'Company Uji Empat', 'address_office' => 'Jl. Uji 4', 'npwp' => '012345678901000', 'perlakuan_ppn' => 'WAPU']);
        DB::table('quotation')->update(['id_customer' => 'CO-004', 'tujuan' => 'company']);
        foreach (['WAPU', 'KB', 'NON'] as $treatment) {
            DB::table('invoice')->where('id', $id)->update(['status' => 'batal']);
            DB::table('quotation')->update(['is_ppn' => $treatment === 'NON' ? 0 : 1]);
            $id = Invoice::save($this->so, $this->invoiceInput(['no_faktur' => $treatment === 'NON' ? null : 'FAKTUR-UJI', 'perlakuan_ppn' => $treatment === 'NON' ? 'PKP' : $treatment]));
            $write('invoice-'.strtolower($treatment), $this->get('/invoicing/'.$id.'/pdf'));
        }
        DB::table('invoice')->where('id', $id)->update(['status' => 'batal']);
        DB::table('penjualan_program')->update(['jenis' => 'b2b', 'id_customer' => 'CO-004']);
        DB::table('quotation')->update(['is_ppn' => 1, 'skema_harga' => 'allin', 'harga_allin' => 20000000, 'diskon' => 500000, 'paket_maks_peserta' => 25, 'tambahan_per_peserta' => 300000]);
        DB::table('paket_produk')->update(['judul' => str_repeat('Program Pengujian Laboratorium ', 4)]);
        for ($n = 3; $n <= 26; $n++) {
            DB::table('quotation_peserta')->insert(['id_quotation' => SalesOrder::row($this->so)->id_quotation, 'nama' => 'Peserta Sintetis dengan nama cukup panjang nomor '.$n, 'status' => 'deal', 'sumber' => 'company']);
        }
        $id = Invoice::save($this->so, $this->invoiceInput(['coa_penjualan' => 803]));
        $write('invoice-b2b-panjang', $this->get('/invoicing/'.$id.'/pdf'));
        $write('sales-order-b2b-panjang', $this->get('/sales-order/'.$this->so.'/pdf'));
        $this->assertSame(10, DB::table('logs')->where('action', 'Cetak')->count());
    }

    public function test_menu_registration_is_idempotent_and_grants_no_new_role_permissions(): void
    {
        $before = DB::table('ms_group_akses')->count();
        (require base_path('database/migrations/2026_11_14_090000_sales_order_invoice.php'))->up();
        foreach (['sales_order', 'invoicing'] as $code) {
            $this->assertSame(1, DB::table('ms_menu')->where('kode', $code)->count());
        }
        $this->assertSame($before, DB::table('ms_group_akses')->count());
    }

    public function test_so_confirmation_letters_require_only_so_view_and_include_deal_only(): void
    {
        $root = storage_path('framework/testing/phase4-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($root.'/uploads/konfirmasi_kehadiran');
        $image = imagecreatetruecolor(100, 50);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagepng($image, $root.'/uploads/konfirmasi_kehadiran/uji.png');
        config(['labmania.document_root' => $root, 'labmania.legacy_document_root' => null]);
        try {
            DB::table('quotation_peserta')->where('nama', 'Peserta Satu')->update(['surat_konfirmasi' => 'uploads/konfirmasi_kehadiran/uji.png', 'surat_konfirmasi_nama' => 'uji.png']);
            DB::table('quotation_peserta')->where('nama', 'Peserta Dua')->update(['status' => 'batal']);
            $user = $this->account('sales4');
            $this->login($user);
            DB::table('ms_user_akses')->insert(['id_user' => $user->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', 'sales_order')->value('id'), 'aksi' => 'lihat']);
            $response = $this->get('/sales-order/'.$this->so.'/letters')->assertOk();
            $this->assertStringStartsWith('%PDF-', $response->getContent());
            $other = DB::table('quotation_peserta')->where('nama', 'Peserta Dua')->value('id');
            $this->get('/sales-order/'.$this->so.'/documents/confirmation/'.$other)->assertNotFound();
        } finally {
            File::deleteDirectory($root);
        }
    }
}
