<?php

namespace Tests\Feature\Sales;

use App\Support\ExpensePdf;
use App\Support\Expenses;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;

/** Overbudget menyatu (OBM/PTB/ILU) dan Print Pengajuan (PB-FR-24): migrasi data lama, cetak, dan hak akses. */
trait ExpenseOverbudgetScenarios
{
    private function pdfTwoPages(): string
    {
        $level = error_reporting();
        error_reporting($level & ~E_DEPRECATED);
        try {
            $m = new Mpdf(['tempDir' => storage_path('app/mpdf')]);
            $m->WriteHTML('<p>Halaman satu</p>');
            $m->AddPage();
            $m->WriteHTML('<p>Halaman dua</p>');

            return $m->Output('', 'S');
        } finally {
            error_reporting($level);
        }
    }

    private function approver6(): \App\Models\User
    {
        $d = $this->user6('approver_cetak', 'Direktur');
        $this->grant6($d, 'approval_pengajuan_biaya', 'lihat', 'approve');

        return $d;
    }

    public function test_print_pengajuan_only_after_approval_with_attachments_scope_and_log(): void
    {
        $this->grant6($this->root6, 'pengajuan_biaya', 'lihat');
        $this->post('/pengajuan-biaya/program/'.$this->program6.'/pengajuan', $this->input6(['jenis' => 'direct_payment', 'bukti' => [
            UploadedFile::fake()->createWithContent('tagihan.pdf', $this->pdfTwoPages()), UploadedFile::fake()->image('nota.png', 300, 200),
        ]]))->assertSessionHasNoErrors();
        $id = (int) DB::table('pengajuan_biaya')->value('id');

        // Waiting Approval tidak dapat dicetak (server menolak) [PB-FR-24].
        $this->get('/pengajuan-biaya/pengajuan/'.$id.'/print')->assertStatus(422);
        $this->assertSame(0, DB::table('logs')->where('action', 'Cetak')->count());

        $this->login6($this->approver6());
        $this->post('/pengajuan-biaya/pengajuan/'.$id.'/setujui')->assertSessionHasNoErrors();
        $this->login6($this->root6);
        $response = $this->get('/pengajuan-biaya/pengajuan/'.$id.'/print')->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        // 1 halaman pengajuan + PDF 2 halaman + 1 gambar = 4 halaman [PB-NFR-09].
        $this->assertSame(4, preg_match_all('#/Type\s*/Page(?![a-z])#', $response->getContent()));
        $this->assertSame(1, DB::table('logs')->where('action', 'Cetak')->where('ref_table', 'pengajuan_biaya')->where('ref_id', $id)->count());

        // Orang di luar tim program (hanya hak lihat) tidak boleh mencetak.
        $outsider = $this->user6('outsider_cetak');
        $this->grant6($outsider, 'pengajuan_biaya', 'lihat');
        $this->login6($outsider);
        $this->get('/pengajuan-biaya/pengajuan/'.$id.'/print')->assertForbidden();
        $this->assertSame(1, DB::table('logs')->where('action', 'Cetak')->count());
    }

    public function test_print_data_uses_server_budget_positions_and_contoh_print_out_format(): void
    {
        $id = Expenses::save($this->program6, $this->input6());
        $this->login6($this->approver6());
        Expenses::transition($id, 'setujui');
        $data = ExpensePdf::data(DB::table('pengajuan_biaya')->where('id', $id)->first());

        $this->assertSame('Print Kasbon - LMI/KS/11/26-001', $data['judul']);
        $this->assertSame(['100000.00', '50000.00', '50000.00', '50000.00'], [$data['posisi']['budget'], $data['posisi']['aktual'], $data['posisi']['pengajuan'], $data['posisi']['sisa']]);
        $this->assertSame(['1.00', '100000.00', '100000.00', '0.50', '50000.00'], [$data['rows'][0]['estimasi_qty'], $data['rows'][0]['estimasi_harga'], $data['rows'][0]['total_budget'], $data['rows'][0]['sisa_qty'], $data['rows'][0]['sisa_budget']]);
        // Format Contoh print out: waktu "(tanggal panjang) - (tanggal panjang)", total qty di baris Total, tanggal approve panjang + jam.
        $this->assertMatchesRegularExpression('/^\(\d{1,2} [A-Z][a-z]+ \d{4}\) - \(\d{1,2} [A-Z][a-z]+ \d{4}\)$/', $data['program']['waktu']);
        $this->assertSame('0.50', $data['total_qty']);
        $this->assertMatchesRegularExpression('/^\d{1,2} [A-Z][a-z]+ \d{4}$/', $data['tgl_approve']);
        $this->assertMatchesRegularExpression('/^\d{2}:\d{2}:\d{2}$/', $data['jam_approve']);
        $this->assertMatchesRegularExpression('/, [A-Z][a-z]+, \d{1,2} [A-Z][a-z]+ \d{4} \[\d{2}:\d{2}:\d{2}\] \/ LMI\/KS\/11\/26-001$/', $data['printed']);
        $this->assertSame('0.00', $data['overbudget']['nominal'], 'Tanpa overbudget: baris OVERBUDGET tidak dicetak');
        $this->assertFalse($data['rows'][0]['luar']);
        $this->assertSame('Fixed Cost', $data['category']);
        $this->assertSame('50.000', ExpensePdf::angka('50000.00'), 'Format rupiah Labmania tanpa "Rp"');
    }

    public function test_migrasi_memindahkan_overbudget_terpakai_dan_menjaga_budget_dan_terpakai(): void
    {
        $migration = require base_path('database/migrations/2026_12_04_100000_pengajuan_overbudget_menyatu.php');
        $migration->down();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('pengajuan_biaya_detail', 'id_overbudget_detail'));
        $audit = ['created_by' => $this->root6->id_user, 'created_date' => now()];
        $header = fn (string $table, string $nomor, string $status, array $extra) => DB::table($table)->insertGetId(['nomor' => $nomor, 'id_penjualan' => $this->program6, 'tipe_biaya' => 'fixed',
            'tanggal' => '2026-11-14', 'status' => $status, 'request_by' => $this->root6->id_user] + $extra + $audit);
        // Overbudget lama disetujui: 40.000 untuk item costing (hanya 30.000 yang terpakai) dan 50.000 item di luar costing (20.000 terpakai).
        $ob = $header('pengajuan_overbudget', 'LMI/OB/11/26-001', 'disetujui', ['alasan' => 'Tambahan lama', 'total' => 90000]);
        DB::table('pengajuan_overbudget_detail')->insert(['id_overbudget' => $ob, 'id_penjualan_biaya' => $this->cost6, 'item' => 'Sewa', 'qty' => 1, 'harga' => 40000, 'total' => 40000] + $audit);
        $outsideDetail = DB::table('pengajuan_overbudget_detail')->insertGetId(['id_overbudget' => $ob, 'id_penjualan_biaya' => null, 'item' => 'Transport', 'qty' => 1, 'harga' => 50000, 'total' => 50000] + $audit);
        $pay = ['jenis' => 'kasbon', 'bank' => 'Bank Uji', 'no_rekening' => '123', 'nama_rekening' => 'Penerima', 'deskripsi' => 'Lama'];
        foreach ([['LMI/KS/11/26-001', 100000, null], ['LMI/KS/11/26-002', 30000, null], ['LMI/KS/11/26-003', 20000, $outsideDetail]] as $n => [$nomor, $total, $legacy]) {
            $id = $header('pengajuan_biaya', $nomor, 'disetujui', $pay + ['total' => $total]);
            DB::table('pengajuan_biaya_detail')->insert(['id_pengajuan' => $id, 'id_penjualan_biaya' => $legacy ? null : $this->cost6, 'id_overbudget_detail' => $legacy, 'item' => $legacy ? 'Transport' : 'Sewa',
                'qty' => 1, 'harga' => $total, 'total' => $total] + $audit);
        }

        $migration->up();

        $details = DB::table('pengajuan_biaya_detail')->orderBy('id_pengajuan')->pluck('nominal_overbudget')->map(fn ($v) => Expenses::money($v))->all();
        $this->assertSame(['0.00', '30000.00', '20000.00'], $details, 'Hanya bagian yang melewati estimasi dan yang terpakai dipindahkan');
        $headers = DB::table('pengajuan_biaya')->orderBy('id')->get(['nominal_overbudget', 'alasan_overbudget']);
        $this->assertSame(['0.00', '30000.00', '20000.00'], $headers->map(fn ($h) => Expenses::money($h->nominal_overbudget))->all());
        $this->assertStringContainsString('Migrasi dari', $headers[1]->alasan_overbudget);
        $this->assertStringContainsString('Tambahan lama', $headers[2]->alasan_overbudget, 'Alasan item di luar costing diambil dari dokumen lama');
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('pengajuan_biaya_detail', 'id_overbudget_detail'));
        $this->assertSame(1, DB::table('pengajuan_overbudget')->count(), 'Tabel arsip lama tidak dihapus');

        $budget = Expenses::budget($this->program6, 'fixed');
        $this->assertSame(['150000.00', '150000.00', '0.00', '50000.00'], [$budget['budget'], $budget['aktual'], $budget['sisa'], $budget['overbudget_disetujui']], 'Terpakai tetap 150.000; budget menutup yang terpakai');
        $this->assertSame(2, DB::table('pengajuan_biaya_detail')->where('nominal_overbudget', '>', 0)->count());
    }

    public function test_rejected_pengajuan_can_be_edited_resubmitted_and_approved(): void
    {
        $this->grant6($this->root6, 'pengajuan_biaya', 'lihat', 'tambah');
        $url = '/pengajuan-biaya/program/'.$this->program6;
        $this->post($url.'/pengajuan', $this->input6(['jenis' => 'direct_payment', 'bukti' => [UploadedFile::fake()->image('lama.png')]]))->assertSessionHasNoErrors();
        $first = DB::table('pengajuan_biaya')->first();
        $resubmit = '/pengajuan-biaya/pengajuan/'.$first->id.'/ajukan-ulang';
        $lampiran = (int) DB::table('pengajuan_biaya_lampiran')->value('id');

        // Masih Waiting Approval: belum boleh diedit.
        $this->post($resubmit, $this->input6())->assertSessionHasErrors('pengajuan');

        $approver = $this->approver6();
        $this->login6($approver);
        $this->post('/pengajuan-biaya/pengajuan/'.$first->id.'/tolak', ['alasan_tolak' => 'Nominal salah'])->assertSessionHasNoErrors();

        $outsider = $this->user6('outsider_revisi');
        $this->grant6($outsider, 'pengajuan_biaya', 'lihat', 'tambah');
        $this->login6($outsider);
        $this->post($resubmit, $this->input6())->assertForbidden();

        $this->login6($this->root6);
        $this->get($url.'?buat=pengajuan&revisi='.$first->id)->assertOk();
        // Direct Payment tidak boleh kehilangan seluruh bukti.
        $this->post($resubmit, $this->input6(['hapus_lampiran' => [$lampiran]]))->assertSessionHasErrors('bukti');
        $this->assertSame(1, DB::table('pengajuan_biaya_lampiran')->count());

        // Jenis dan kategori kiriman klien diabaikan.
        $this->post($resubmit, $this->input6(['jenis' => 'kasbon', 'tipe_biaya' => 'variable', 'hapus_lampiran' => [$lampiran], 'bukti' => [UploadedFile::fake()->image('baru.png')],
            'items' => [['key' => 'c'.$this->cost6, 'qty' => '0.25', 'harga' => '100000']]]))->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('pengajuan_biaya')->count());
        $this->assertDatabaseHas('pengajuan_biaya', ['id' => $first->id, 'nomor' => $first->nomor, 'jenis' => 'direct_payment', 'tipe_biaya' => 'fixed', 'status' => 'menunggu', 'total' => 25000,
            'alasan_tolak' => null, 'approved_by' => null, 'request_by' => $first->request_by]);
        $this->assertSame([25000.0], DB::table('pengajuan_biaya_detail')->pluck('total')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(['baru.png'], DB::table('pengajuan_biaya_lampiran')->pluck('nama_file')->all());
        $this->assertSame('75000.00', Expenses::budget($this->program6, 'fixed')['sisa']);
        $this->assertStringContainsString('Nominal salah', DB::table('logs')->where('action', 'Ajukan Ulang')->value('description'));

        $this->login6($approver);
        $this->post('/pengajuan-biaya/pengajuan/'.$first->id.'/setujui')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pengajuan_biaya', ['id' => $first->id, 'status' => 'disetujui']);
    }

    public function test_tanggal_dibutuhkan_wajib_tidak_boleh_lampau_dan_ikut_tercetak(): void
    {
        $this->grant6($this->root6, 'pengajuan_biaya', 'lihat', 'tambah');
        $url = '/pengajuan-biaya/program/'.$this->program6.'/pengajuan';
        $this->post($url, $this->input6(['tgl_dibutuhkan' => '']))->assertSessionHasErrors('tgl_dibutuhkan');
        $this->post($url, $this->input6(['tgl_dibutuhkan' => '2026-11-13']))->assertSessionHasErrors('tgl_dibutuhkan');
        $this->assertSame(0, DB::table('pengajuan_biaya')->count());

        // Hari ini boleh.
        $this->post($url, $this->input6(['tgl_dibutuhkan' => '2026-11-14']))->assertSessionHasNoErrors();
        $row = DB::table('pengajuan_biaya')->first();
        $this->assertSame('2026-11-14', substr((string) $row->tgl_dibutuhkan, 0, 10));
        $this->assertSame('14 November 2026', ExpensePdf::data($row)['tgl_dibutuhkan']);

        $this->login6($this->approver6());
        $this->post('/pengajuan-biaya/pengajuan/'.$row->id.'/tolak', ['alasan_tolak' => 'Jadwal mundur'])->assertSessionHasNoErrors();
        $this->login6($this->root6);
        $this->post('/pengajuan-biaya/pengajuan/'.$row->id.'/ajukan-ulang', $this->input6(['tgl_dibutuhkan' => '2026-11-20']))->assertSessionHasNoErrors();
        $this->assertSame('2026-11-20', substr((string) DB::table('pengajuan_biaya')->value('tgl_dibutuhkan'), 0, 10));
    }
}
