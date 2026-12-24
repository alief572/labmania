<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\ExpenseReports;
use App\Support\Expenses;
use App\Support\Navigation;
use App\Support\QuotationFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Expense Report Kasbon (ER-FR-01 – ER-FR-16): alur status, perhitungan server, dampak budget, hak akses, dan jurnal tampilan. */
trait ExpenseReportScenarios
{
    private function finance6(): User
    {
        $f = $this->user6('finance_er', 'Direktur');
        $this->grant6($f, 'approval_expense_report', 'lihat', 'approve');
        $this->grant6($f, 'verifikasi_pengembalian_kasbon', 'lihat', 'ubah');
        $this->grant6($f, 'expense_report', 'lihat', 'ubah');

        return $f;
    }

    /** Kasbon Paid milik root (Superadmin): Rp 50.000 pada item Sewa (kuota 0,5 x 100.000). */
    private function kasbonPaid6(): int
    {
        $this->login6($this->root6);
        $id = Expenses::save($this->program6, $this->input6());
        $this->login6($this->approver6());
        Expenses::transition($id, 'setujui');
        $this->login6($this->root6);
        Expenses::transition($id, 'paid', ['paid_date' => '2026-11-14']);

        return $id;
    }

    private function nota6(string $name = 'nota.png'): array
    {
        return QuotationFiles::store(UploadedFile::fake()->image($name, 200, 100), false, 'uploads/expense_report/');
    }

    private function report6(int $kasbon, string $qty, string $harga, ?array $nota = null): int
    {
        $detail = (int) DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $kasbon)->value('id');

        return ExpenseReports::save($kasbon, ['keterangan' => 'Pertanggungjawaban', 'items' => [['id' => $detail, 'qty' => $qty, 'harga' => $harga]]], [$detail => [$nota ?? $this->nota6()]])['id'];
    }

    public function test_expense_report_only_for_paid_kasbon_and_requires_nota_per_realized_item(): void
    {
        $this->login6($this->root6);
        $direct = Expenses::save($this->program6, $this->input6(['jenis' => 'direct_payment']));
        $kasbon = Expenses::save($this->program6, $this->input6());
        $detail = (int) DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $kasbon)->value('id');
        foreach ([$direct, $kasbon] as $id) {
            try {
                ExpenseReports::save($id, ['keterangan' => 'x', 'items' => [['id' => $detail, 'qty' => '1', 'harga' => '1000']]]);
                $this->fail('Harus ditolak');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('pengajuan', $e->errors(), 'Direct Payment dan Kasbon belum Paid ditolak [ER-NFR-01]');
            }
        }
        $this->login6($this->approver6());
        Expenses::transition($kasbon, 'setujui');
        $this->login6($this->root6);
        Expenses::transition($kasbon, 'paid', ['paid_date' => '2026-11-14']);

        try {
            ExpenseReports::save($kasbon, ['keterangan' => 'x', 'items' => [['id' => $detail, 'qty' => '1', 'harga' => '30000']]]);
            $this->fail('Bukti nota wajib');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Sewa', $e->errors()['bukti'][0], 'Pesan menyebut item yang belum ada bukti [ER-FR-05]');
        }
        try {
            ExpenseReports::save($kasbon, ['keterangan' => 'x', 'items' => [['id' => $detail, 'qty' => '0', 'harga' => '30000']]]);
            $this->fail('Total realisasi harus > 0');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }
        $this->assertSame(0, DB::table('expense_report')->count());
        // Detail Program Kasbon (mockup viewErProg): kasbon Paid berstatus New, membawa nomor ER untuk "Lihat Expense (nomor)".
        $this->get('/expense-report/program/'.$this->program6)->assertOk()->assertInertia(fn ($p) => $p->component('ExpenseReport/Detail')
            ->where('cards.fixed.rows.0.status', 'New')->where('cards.fixed.rows.0.nomor_report', null)->has('program.alamat_customer'));
        // Form (mockup viewErForm): preview jurnal memakai COA config yang sama dengan jurnal server.
        $this->get('/expense-report/kasbon/'.$kasbon.'/buat')->assertOk()->assertInertia(fn ($p) => $p->component('ExpenseReport/Form')
            ->where('coa.company', config('labmania.expense_coa.company'))->has('coa.uang_muka_kasbon.coa')->has('program.alamat_customer')->where('report', null));
        // Setelah simpan kembali ke daftar Expense Report (mockup: state.erTab = 'ls'; go('er')).
        $this->post('/expense-report/kasbon/'.$kasbon, ['keterangan' => 'Pertanggungjawaban', 'items' => [['id' => $detail, 'qty' => '1', 'harga' => '30000']],
            'bukti' => [$detail => [UploadedFile::fake()->createWithContent('nota.pdf', "%PDF-1.4
1 0 obj<<>>endobj
trailer<<>>
%%EOF")]]])->assertSessionHasNoErrors()->assertRedirect('/expense-report');
        $this->assertSame(1, DB::table('expense_report')->where('id_pengajuan', $kasbon)->count());
        // Approval Expense Report (mockup listErAppr): tiap baris membawa Sales / Trainer / Customer; cari juga lewat keterangan.
        $this->getJson('/expense-report/approval/data')->assertOk()->assertJsonPath('data.0.nomor_kasbon', DB::table('pengajuan_biaya')->where('id', $kasbon)->value('nomor'))
            ->assertJsonStructure(['data' => [['nomor', 'nomor_kasbon', 'tipe_biaya', 'program_nomor', 'judul', 'keterangan', 'pemohon', 'selisih', 'tim' => ['sales', 'trainer', 'company']]]]);
        $this->getJson('/expense-report/approval/data?q=Pertanggungjawaban')->assertOk()->assertJsonPath('recordsFiltered', 1);
        // Superadmin bertindak seperti Finance, termasuk untuk laporannya sendiri; setelah keputusan kembali ke daftar Approval.
        $erId = (int) DB::table('expense_report')->where('id_pengajuan', $kasbon)->value('id');
        $this->get('/expense-report/'.$erId.'?dari=approval')->assertOk()->assertInertia(fn ($p) => $p->component('ExpenseReport/Show')->where('can.approve', true)->has('program.alamat_customer'));
        $this->post('/expense-report/'.$erId.'/setujui')->assertSessionHasNoErrors()->assertRedirect('/expense-report/approval')
            ->assertSessionHas('success', 'Disetujui Finance. Jurnal disimpan. Piutang Rp 20.000 masuk tab Pengembalian Kasbon pemohon.');
    }

    public function test_pajak_laporan_program_ikut_selisih_dan_aktual_tetap_realisasi(): void
    {
        $kasbon = $this->kasbonPaid6();
        $detail = (int) DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $kasbon)->value('id');
        $input = fn (bool $kena) => ['keterangan' => 'Pajak', 'ppn' => '4400', 'pph' => '800', 'pph_jenis' => '23', 'items' => [['id' => $detail, 'qty' => '1', 'harga' => '40000', 'kena_pph' => $kena, 'tanggal' => '2026-11-14']]];
        try {
            ExpenseReports::save($kasbon, $input(false), [$detail => [$this->nota6()]]);
            $this->fail('PPh tanpa item Kena PPh harus ditolak');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pph', $e->errors());
        }
        $id = ExpenseReports::save($kasbon, $input(true), [$detail => [$this->nota6()]])['id'];
        $r = DB::table('expense_report')->where('id', $id)->first();
        // Kasbon 50.000 - realisasi 40.000 - PPN 4.400.
        $this->assertSame([40000, 4400, 800, 5600, 'lebih_kasbon'], [(int) $r->total_realisasi, (int) $r->ppn, (int) $r->pph, (int) $r->selisih, $r->tipe]);
        $journal = ExpenseReports::journal($r, DB::table('pengajuan_biaya')->where('id', $kasbon)->first())['expense'];
        $this->assertSame(array_sum(array_column($journal, 'debit')), array_sum(array_column($journal, 'kredit')));
        $this->assertContains('2104-01-03', array_column($journal, 'coa'));
        $this->login6($this->finance6());
        $this->post('/expense-report/'.$id.'/setujui')->assertSessionHasNoErrors();
        $this->assertSame('40000.00', Expenses::budget($this->program6, 'fixed')['aktual'], 'Aktual memakai realisasi saja [ESP-26]');
    }

    public function test_lebih_kasbon_flow_approve_return_verify_and_budget_uses_realisasi(): void
    {
        $kasbon = $this->kasbonPaid6();
        $this->assertSame('50000.00', Expenses::budget($this->program6, 'fixed')['aktual'], 'Sebelum laporan disetujui, Aktual = nominal kasbon');
        $id = $this->report6($kasbon, '1', '30000');
        $r = DB::table('expense_report')->where('id', $id)->first();
        $this->assertSame(['LMI/ER/11/26-001', '50000', '30000', '20000', 'lebih_kasbon', 'menunggu'], [$r->nomor, (string) (int) $r->total_kasbon, (string) (int) $r->total_realisasi, (string) (int) $r->selisih, $r->tipe, $r->status]);
        $this->assertSame(['ajukan'], DB::table('expense_report_riwayat')->where('id_expense_report', $id)->pluck('aksi')->all());

        // Pemohon tidak dapat menyetujui laporannya sendiri, kecuali superadmin (05-12-2026); Finance dapat [ER-NFR-03].
        $this->assertTrue(ExpenseReports::mayDecideOwn((int) $this->root6->id_user));
        $finance = $this->finance6();
        $this->login6($finance);
        $this->assertFalse(ExpenseReports::mayDecideOwn((int) $finance->id_user));
        $this->post('/expense-report/'.$id.'/setujui')->assertSessionHasNoErrors();
        $this->assertSame('menunggu_pengembalian', DB::table('expense_report')->where('id', $id)->value('status'));
        $budget = Expenses::budget($this->program6, 'fixed');
        $this->assertSame(['30000.00', '70000.00'], [$budget['aktual'], $budget['sisa']], 'Lebih kasbon membebaskan budget: Aktual memakai realisasi [ER-FR-13]');
        $this->assertSame('0.00', $budget['lebih_expense']);
        $this->post('/expense-report/'.$id.'/setujui')->assertSessionHasErrors('expense_report');

        // Pemohon mengirim bukti pengembalian; tanggal masa depan ditolak.
        $this->login6($this->root6);
        $proof = fn (array $over = []) => $over + ['kembali_bank' => 'Bank BCA PT LabMania', 'kembali_tanggal' => '2026-11-14', 'bukti' => [UploadedFile::fake()->image('transfer.png'), UploadedFile::fake()->image('mutasi.png')]];
        $this->post('/expense-report/'.$id.'/pengembalian', $proof(['kembali_tanggal' => '2026-11-20']))->assertSessionHasErrors('kembali_tanggal');
        $this->post('/expense-report/'.$id.'/pengembalian', $proof(['bukti' => null]))->assertSessionHasErrors('bukti');
        $this->post('/expense-report/'.$id.'/pengembalian', $proof())->assertSessionHasNoErrors();
        $this->assertSame('menunggu_verifikasi', DB::table('expense_report')->where('id', $id)->value('status'));
        $this->assertSame(2, DB::table('expense_report_lampiran')->where('id_expense_report', $id)->where('jenis', 'bukti_pengembalian')->whereNull('id_expense_report_detail')->count());

        // Verifikasi: checklist lengkap wajib; tolak wajib catatan dan mengembalikan ke Perlu Upload.
        $this->login6($finance);
        $this->get('/expense-report/verifikasi/'.$id)->assertOk()->assertInertia(fn ($p) => $p->component('ExpenseReport/VerifikasiDetail')->where('canVerify', true)->has('files', 2));
        $this->post('/expense-report/'.$id.'/verifikasi/verifikasi', ['checklist' => ['1', '1']])->assertSessionHasErrors('checklist');
        $this->post('/expense-report/'.$id.'/verifikasi/tolak', ['catatan' => ''])->assertSessionHasErrors('catatan');
        $this->post('/expense-report/'.$id.'/verifikasi/tolak', ['catatan' => 'Nominal tidak cocok'])->assertSessionHasNoErrors();
        $this->assertSame(['menunggu_pengembalian', 'Nominal tidak cocok'], [DB::table('expense_report')->where('id', $id)->value('status'), DB::table('expense_report')->where('id', $id)->value('catatan_verifikasi')]);
        $this->login6($this->root6);
        $this->post('/expense-report/'.$id.'/pengembalian', $proof())->assertSessionHasNoErrors();
        $this->login6($finance);
        $this->post('/expense-report/'.$id.'/verifikasi/verifikasi', ['checklist' => ['1', '1', '1'], 'catatan' => 'Dana masuk'])->assertSessionHasNoErrors();
        $this->assertSame('selesai', DB::table('expense_report')->where('id', $id)->value('status'));
        $this->assertSame(['ajukan', 'setujui', 'kirim_bukti', 'tolak_verifikasi', 'kirim_bukti', 'verifikasi'], DB::table('expense_report_riwayat')->where('id_expense_report', $id)->orderBy('id')->pluck('aksi')->all());
        $this->assertSame(1, DB::table('logs')->where('action', 'Setujui')->where('ref_table', 'expense_report')->count(), 'Satu log per aksi [ER-NFR-05]');
    }

    public function test_lebih_expense_flow_marks_lebih_expense_and_finance_pays_reimburse(): void
    {
        $kasbon = $this->kasbonPaid6();
        $id = $this->report6($kasbon, '1', '80000');
        $this->assertSame(['lebih_expense', '-30000'], [DB::table('expense_report')->where('id', $id)->value('tipe'), (string) (int) DB::table('expense_report')->where('id', $id)->value('selisih')]);
        $finance = $this->finance6();
        $this->login6($finance);
        $this->post('/expense-report/'.$id.'/setujui')->assertSessionHasNoErrors();
        $this->assertSame('menunggu_reimburse', DB::table('expense_report')->where('id', $id)->value('status'));
        $budget = Expenses::budget($this->program6, 'fixed');
        // Lebih expense bukan overbudget: ikut Aktual lewat realisasi, ditandai terpisah, dan tidak menambah budget.
        $this->assertSame(['100000.00', '80000.00', '20000.00', '30000.00', '0.00'], [$budget['budget'], $budget['aktual'], $budget['sisa'], $budget['lebih_expense'], $budget['overbudget_disetujui']]);

        $this->post('/expense-report/'.$id.'/reimburse', ['reimburse_date' => '2026-11-20'])->assertSessionHasErrors('reimburse_date');
        $this->post('/expense-report/'.$id.'/reimburse', [])->assertSessionHasErrors('reimburse_date');
        $this->post('/expense-report/'.$id.'/reimburse', ['reimburse_date' => '2026-11-14', 'reimburse_keterangan' => 'Transfer reimburse'])->assertSessionHasNoErrors();
        $this->assertSame(['selesai', '2026-11-14'], [DB::table('expense_report')->where('id', $id)->value('status'), DB::table('expense_report')->where('id', $id)->value('reimburse_date')]);

        // Tanpa hak Manage Expense Report, Tandai Dibayar ditolak.
        $other = $this->user6('tanpa_manage');
        $this->grant6($other, 'expense_report', 'lihat');
        $this->login6($other);
        $this->post('/expense-report/'.$id.'/reimburse', ['reimburse_date' => '2026-11-14'])->assertForbidden();
    }

    public function test_balance_finishes_on_approval_and_journal_is_balanced(): void
    {
        $kasbon = $this->kasbonPaid6();
        $id = $this->report6($kasbon, '0.5', '100000');
        $this->assertSame('balance', DB::table('expense_report')->where('id', $id)->value('tipe'));
        $this->login6($this->finance6());
        $this->post('/expense-report/'.$id.'/setujui')->assertSessionHasNoErrors();
        $this->assertSame('selesai', DB::table('expense_report')->where('id', $id)->value('status'));

        foreach ([['1', '30000'], ['1', '80000']] as $n => [$qty, $price]) {
            $this->login6($this->root6);
            DB::table('expense_report')->where('id', $id)->update(['status' => 'menunggu']);
            DB::table('expense_report_detail')->where('id_expense_report', $id)->update(['qty' => $qty, 'harga' => $price, 'total' => $price]);
            DB::table('expense_report')->where('id', $id)->update(['total_realisasi' => $price, 'selisih' => 50000 - (int) $price, 'tipe' => $n === 0 ? 'lebih_kasbon' : 'lebih_expense']);
            $report = DB::table('expense_report')->where('id', $id)->first();
            $journal = ExpenseReports::journal($report, DB::table('pengajuan_biaya')->where('id', $kasbon)->first());
            $this->assertSame('Preview', $journal['status']);
            $this->assertSame(array_sum(array_column($journal['expense'], 'debit')), array_sum(array_column($journal['expense'], 'kredit')), 'Jurnal expense seimbang [ER-FR-12]');
            // Biaya uji tidak bertaut Master Rate dan akun kasbon tidak ada di GL uji: jatuh ke COA cadangan.
            $this->assertSame('1304-01-01', $journal['expense'][0]['coa']);
            if ($n === 0) {
                $this->assertSame(array_sum(array_column($journal['pengembalian'], 'debit')), array_sum(array_column($journal['pengembalian'], 'kredit')));
                $this->assertSame(['Draft'], [$journal['status_pengembalian']]);
            } else {
                $this->assertSame([], $journal['pengembalian'], 'Pengembalian hanya untuk lebih kasbon');
            }
        }
    }

    public function test_journal_takes_cost_account_from_master_rate(): void
    {
        $kasbon = $this->kasbonPaid6();
        $cost = DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $kasbon)->value('id_penjualan_biaya');
        $rate = DB::table('ms_rate')->insertGetId(['kode' => 'FC-COA', 'tipe' => 'fixed', 'item' => 'Sewa', 'id_satuan' => DB::table('ms_satuan')->value('id') ?? DB::table('ms_satuan')->insertGetId(['nama' => 'Event']), 'default_cost' => 1, 'coa' => '5010-10-3', 'aktif' => 1]);
        DB::table('penjualan_program_biaya')->where('id', $cost)->update(['id_rate' => $rate]);
        $id = $this->report6($kasbon, '1', '30000');

        $journal = ExpenseReports::journal(DB::table('expense_report')->where('id', $id)->first(), DB::table('pengajuan_biaya')->where('id', $kasbon)->first())['expense'];
        $this->assertSame(['5010-10-3', '30000'], [$journal[0]['coa'], $journal[0]['debit']]);
        $this->assertSame(array_sum(array_column($journal, 'debit')), array_sum(array_column($journal, 'kredit')));
        foreach ($journal as $line) {
            $this->assertStringStartsNotWith('COA-PLACEHOLDER', $line['coa']);
        }
    }

    public function test_reject_then_revise_keeps_number_replaces_nota_and_restarts_approval(): void
    {
        $kasbon = $this->kasbonPaid6();
        $first = $this->nota6('lama.png');
        $id = $this->report6($kasbon, '1', '30000', $first);
        $finance = $this->finance6();
        $this->login6($finance);
        $this->post('/expense-report/'.$id.'/tolak', ['alasan_tolak' => ''])->assertSessionHasErrors('alasan_tolak');
        $this->post('/expense-report/'.$id.'/tolak', ['alasan_tolak' => 'Nota buram'])->assertSessionHasNoErrors();
        $this->assertSame(['ditolak', 'Nota buram'], [DB::table('expense_report')->where('id', $id)->value('status'), DB::table('expense_report')->where('id', $id)->value('alasan_tolak')]);

        $this->login6($this->root6);
        $detail = (int) DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $kasbon)->value('id');
        // Revisi tanpa unggah ulang: nota lama tetap dipakai; nomor sama; approval dari awal.
        $this->post('/expense-report/kasbon/'.$kasbon, ['keterangan' => 'Revisi', 'items' => [['id' => $detail, 'qty' => '1', 'harga' => '40000']]])->assertSessionHasNoErrors();
        $r = DB::table('expense_report')->where('id', $id)->first();
        $this->assertSame(['LMI/ER/11/26-001', 'menunggu', null, 40000], [$r->nomor, $r->status, $r->alasan_tolak, (int) $r->total_realisasi]);
        $this->assertSame(1, DB::table('expense_report')->count());
        $this->assertFileExists(config('labmania.document_root').'/'.$first['path']);

        // Revisi kedua dengan nota baru: berkas lama dibuang.
        DB::table('expense_report')->where('id', $id)->update(['status' => 'ditolak']);
        $this->post('/expense-report/kasbon/'.$kasbon, ['keterangan' => 'Revisi 2', 'items' => [['id' => $detail, 'qty' => '1', 'harga' => '45000']], 'bukti' => [$detail => [UploadedFile::fake()->image('baru.png')]]])->assertSessionHasNoErrors();
        $this->assertFileDoesNotExist(config('labmania.document_root').'/'.$first['path']);
        $this->assertSame(1, DB::table('expense_report_lampiran')->where('jenis', 'nota')->count());
        $this->assertSame(['ajukan', 'tolak', 'revisi', 'revisi'], DB::table('expense_report_riwayat')->where('id_expense_report', $id)->orderBy('id')->pluck('aksi')->all());

        // Laporan yang tidak Ditolak tidak dapat direvisi; berkas 3 MB atau bertipe salah ditolak [ER-NFR-04].
        $this->post('/expense-report/kasbon/'.$kasbon, ['keterangan' => 'x', 'items' => [['id' => $detail, 'qty' => '1', 'harga' => '1000']]])->assertSessionHasErrors('pengajuan');
        DB::table('expense_report')->where('id', $id)->update(['status' => 'ditolak']);
        $this->post('/expense-report/kasbon/'.$kasbon, ['keterangan' => 'x', 'items' => [['id' => $detail, 'qty' => '1', 'harga' => '1000']], 'bukti' => [$detail => [UploadedFile::fake()->create('besar.pdf', 3000)]]])->assertSessionHasErrors('bukti.'.$detail.'.0');
        $this->post('/expense-report/kasbon/'.$kasbon, ['keterangan' => 'x', 'items' => [['id' => $detail, 'qty' => '1', 'harga' => '1000']], 'bukti' => [$detail => [UploadedFile::fake()->create('x.exe', 10)]]])->assertSessionHasErrors('bukti.'.$detail.'.0');
    }

    public function test_satu_pintu_tab_pengajuan_biaya_form_dan_alamat_kembali(): void
    {
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_11_090000_coa_expense', '2026_12_24_090000_kasbon_pr', '2026_12_25_090000_expense_lap', '2027_01_22_090000_expense_lap_item_kasbon', '2027_01_23_090000_expense_lap_pajak'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        $kasbon = $this->kasbonPaid6();
        $detail = (int) DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $kasbon)->value('id');
        $this->getJson('/expense-report/kasbon-terbuka')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $kasbon)->assertJsonPath('data.0.kategori', 'Fixed Cost');
        $this->get('/expense-report/kasbon/'.$kasbon.'/buat?asal=expense')->assertOk()->assertInertia(fn ($p) => $p->component('ExpenseLap/FormProgram'));

        $other = $this->user6('orang_lain_er');
        $this->login6($other);
        $this->getJson('/expense-report/kasbon-terbuka')->assertForbidden();
        $this->grant6($other, 'expense_report', 'lihat', 'tambah');
        $this->getJson('/expense-report/kasbon-terbuka')->assertOk()->assertJsonCount(0, 'data');

        $this->login6($this->root6);
        $body = fn (string $ket) => ['asal' => 'expense', 'keterangan' => 'Pertanggungjawaban', 'items' => [['id' => $detail, 'qty' => '1', 'harga' => '30000', 'keterangan' => $ket]],
            'bukti' => [$detail => [UploadedFile::fake()->image('nota.png')]]];
        $this->post('/expense-report/kasbon/'.$kasbon, $body(str_repeat('a', 301)))->assertSessionHasErrors('items.0.keterangan');
        $this->post('/expense-report/kasbon/'.$kasbon, $body(str_repeat('a', 300)))->assertSessionHasNoErrors()->assertRedirect('/expense')->assertSessionHas('laporan_program');
        $this->assertSame(300, strlen((string) DB::table('expense_report_detail')->value('keterangan')));
        $this->getJson('/expense-report/kasbon-terbuka')->assertOk()->assertJsonCount(0, 'data');
    }

    private function tabelExpense6(): void
    {
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_11_090000_coa_expense', '2026_12_24_090000_kasbon_pr', '2026_12_25_090000_expense_lap', '2027_01_22_090000_expense_lap_item_kasbon', '2027_01_23_090000_expense_lap_pajak'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
    }

    private function daftar6(string $url): array
    {
        return $this->getJson($url)->assertOk()->json();
    }

    public function test_daftar_gabungan_memuat_laporan_program_dari_tolak_sampai_pengembalian(): void
    {
        $this->tabelExpense6();
        $kasbon = $this->kasbonPaid6();
        $id = $this->report6($kasbon, '1', '30000');
        $finance = $this->finance6();

        $this->login6($this->root6);
        $row = $this->daftar6('/expense/data')['data'][0];
        $this->assertSame(['program', $id, 'Pengajuan Biaya', '/expense-report/'.$id.'?dari=expense', null], [$row['sumber'], $row['id'], $row['jenis_label'], $row['view_url'], $row['revisi_url']]);
        $this->assertSame(0, $this->daftar6('/expense/data?jenis=direct')['recordsFiltered']);
        $this->assertSame(1, $this->daftar6('/expense/data?jenis=program')['recordsFiltered']);
        $this->assertSame(1, $this->daftar6('/expense/semua/data?q='.urlencode((string) $row['program_nomor']))['recordsFiltered']);

        // Ditolak Finance: revisi lewat form Input Expense, nomor tetap.
        $this->login6($finance);
        $this->post('/expense-report/'.$id.'/tolak', ['alasan_tolak' => 'Nota buram'])->assertSessionHasNoErrors();
        $this->login6($this->root6);
        $row = $this->daftar6('/expense/data')['data'][0];
        $this->assertSame(['/expense-report/kasbon/'.$kasbon.'/buat?asal=expense', 'Nota buram', 'st-ditolak'], [$row['revisi_url'], $row['tolak_alasan'], $row['pill']]);
        $detail = (int) DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $kasbon)->value('id');
        $this->post('/expense-report/kasbon/'.$kasbon, ['asal' => 'expense', 'keterangan' => 'Revisi', 'items' => [['id' => $detail, 'qty' => '1', 'harga' => '30000']]])->assertSessionHasNoErrors()->assertRedirect('/expense');
        $this->assertSame([1, $row['no_doc']], [DB::table('expense_report')->count(), DB::table('expense_report')->value('nomor')]);

        // Disetujui dengan sisa kasbon: muncul di Perlu Upload, upload kembali ke Input Expense.
        $this->login6($finance);
        $this->post('/expense-report/'.$id.'/setujui')->assertSessionHasNoErrors();
        $this->login6($this->root6);
        $perlu = $this->daftar6('/expense/pengembalian/data?mode=own&sub=perlu')['data'];
        $this->assertSame([[$id, true, '/expense-report/'.$id.'/pengembalian?asal=expense']], array_map(fn ($r) => [$r['id'], $r['can_send'], $r['kembali_url']], $perlu));
        $this->get('/expense-report/'.$id.'/pengembalian?asal=expense')->assertOk()->assertInertia(fn ($p) => $p->where('asal', 'expense'));
        $this->post('/expense-report/'.$id.'/pengembalian', ['asal' => 'expense', 'kembali_bank' => 'Bank BCA PT LabMania', 'kembali_tanggal' => '2026-11-14', 'bukti' => [UploadedFile::fake()->image('tf.png')]])
            ->assertSessionHasNoErrors()->assertRedirect('/expense?tab=kembali&sub=verif');
        $this->assertSame([0, 1], [$this->daftar6('/expense/pengembalian/data?mode=own&sub=perlu')['recordsFiltered'], $this->daftar6('/expense/pengembalian/data?mode=own&sub=verif')['recordsFiltered']]);
        // Jumlah kolom yang dikirim tabel di halaman harus diterima (7 kolom data + nomor urut).
        $kolom = fn (int $n) => http_build_query(['columns' => array_fill(0, $n, ['searchable' => 'true'])]);
        foreach (['/expense/pengembalian/data?mode=own&sub=verif&' => 8, '/expense/selisih/data?mode=own&sub=belum&' => 8, '/expense/data?' => 10] as $url => $n) {
            $this->getJson($url.$kolom($n))->assertOk();
        }
    }

    public function test_daftar_gabungan_lebih_expense_program_dan_batas_hak(): void
    {
        $this->tabelExpense6();
        $id = $this->report6($this->kasbonPaid6(), '1', '60000');
        $finance = $this->finance6();
        $this->login6($finance);
        $this->post('/expense-report/'.$id.'/setujui')->assertSessionHasNoErrors();

        // Finance bukan pemohon: tidak ada di Input Expense, ada di Expense List dengan Tandai Dibayar.
        $this->grant6($finance, 'expense_lap', 'lihat');
        $this->grant6($finance, 'expense_lap_list', 'lihat');
        $this->login6($finance);
        $this->assertSame(0, $this->daftar6('/expense/data')['recordsFiltered']);
        $all = $this->daftar6('/expense/selisih/data?mode=all&sub=belum')['data'];
        $this->assertSame([[$id, true, '/expense-report/'.$id.'?dari=expense_list']], array_map(fn ($r) => [$r['id'], $r['can_pay'], $r['view_url']], $all));
        $this->assertSame(0, $this->daftar6('/expense/selisih/data?mode=all&sub=proses')['recordsFiltered']);
        $this->post('/expense-report/'.$id.'/reimburse', ['reimburse_date' => '2026-11-14'])->assertSessionHasNoErrors();
        $this->assertSame([0, 1], [$this->daftar6('/expense/selisih/data?mode=all&sub=belum')['recordsFiltered'], $this->daftar6('/expense/selisih/data?mode=all&sub=selesai')['recordsFiltered']]);

        // Tanpa hak View Expense Report baris program tidak tampil; dengan hak itu pun pemohon lain tidak melihat milik orang.
        $other = $this->user6('pemakai_daftar');
        $this->grant6($other, 'expense_lap', 'lihat');
        $this->grant6($other, 'expense_lap_list', 'lihat');
        $this->login6($other);
        $this->assertSame([0, 0], [$this->daftar6('/expense/data')['recordsFiltered'], $this->daftar6('/expense/semua/data')['recordsFiltered']]);
        $this->grant6($other, 'expense_report', 'lihat');
        $this->assertSame([0, 0], [$this->daftar6('/expense/data')['recordsFiltered'], $this->daftar6('/expense/semua/data')['recordsFiltered']]);
    }

    public function test_menu_expense_report_disembunyikan_tetapi_hak_dan_alamat_tetap(): void
    {
        $permissions = \App\Support\Permissions::map($this->root6);
        $this->assertContains('Add', $permissions['expense_report'], 'Hak tetap ada karena menunya tetap aktif');
        $this->assertNotContains('expense_report', array_column(Navigation::items($permissions), 'menu'));
        $this->assertContains('approval_expense_report', array_column(Navigation::items($permissions), 'menu'));
        $this->login6($this->root6);
        $this->get('/expense-report')->assertOk();
    }

    public function test_visibility_download_and_menu_counts_follow_roles(): void
    {
        // Pemohon bukan Superadmin: hanya laporannya sendiri; Finance melihat semua; orang lain 403.
        $pemohon = $this->user6('pemohon_er');
        DB::table('ms_user_karyawan')->where('id', DB::table('ms_user_karyawan')->value('id'))->update(['id_user' => $pemohon->id_user]);
        foreach (['pengajuan_biaya' => ['lihat', 'tambah', 'ubah'], 'expense_report' => ['lihat', 'tambah']] as $menu => $actions) {
            $this->grant6($pemohon, $menu, ...$actions);
        }
        $this->login6($pemohon);
        $kasbon = Expenses::save($this->program6, $this->input6());
        $this->login6($this->approver6());
        Expenses::transition($kasbon, 'setujui');
        $this->login6($pemohon);
        $this->grant6($this->root6, 'pengajuan_biaya', 'ubah');
        DB::table('pengajuan_biaya')->where('id', $kasbon)->update(['status' => 'paid', 'paid_by' => $pemohon->id_user, 'paid_date' => '2026-11-14']);
        $nota = $this->nota6();
        $id = $this->report6($kasbon, '1', '30000', $nota);
        $notaId = (int) DB::table('expense_report_lampiran')->value('id');

        $this->get('/expense-report/'.$id)->assertOk();
        $this->get('/documents/expense_report/'.$notaId)->assertOk();
        $this->getJson('/expense-report/data')->assertOk()->assertJsonCount(1, 'data');

        $outsider = $this->user6('luar_er');
        $this->grant6($outsider, 'expense_report', 'lihat');
        $this->login6($outsider);
        $this->get('/expense-report/'.$id)->assertForbidden();
        $this->get('/documents/expense_report/'.$notaId)->assertForbidden();
        $this->getJson('/expense-report/data')->assertOk()->assertJsonCount(0, 'data');
        $nothing = $this->user6('tanpa_menu');
        $this->login6($nothing);
        $this->get('/expense-report')->assertForbidden();
        $this->post('/expense-report/kasbon/'.$kasbon, ['keterangan' => 'x', 'items' => [['id' => 1, 'qty' => '1', 'harga' => '1']]])->assertForbidden();

        $finance = $this->finance6();
        $this->login6($finance);
        $this->get('/expense-report/'.$id)->assertOk();
        $this->get('/documents/expense_report/'.$notaId)->assertOk();
        $this->getJson('/expense-report/approval/data')->assertOk()->assertJsonPath('meta.counts.menunggu', 1)->assertJsonPath('data.0.nomor', 'LMI/ER/11/26-001');
        // Badge menu Approval = yang menunggu keputusan Finance [ER-FR-14].
        $codes = ['expense_report', 'approval_expense_report', 'verifikasi_pengembalian_kasbon'];
        foreach ($codes as $code) {
            DB::table('ms_menu')->where('kode', $code)->update(['parent_id' => 0, 'link' => collect(config('navigation'))->firstWhere('menu', $code)['url']]);
        }
        $items = collect(Navigation::items(array_fill_keys($codes, ['View'])))->keyBy('menu');
        $this->assertSame(1, $items['approval_expense_report']['count']);
        $this->assertSame(0, $items['verifikasi_pengembalian_kasbon']['count']);
    }

    public function test_pengajuan_list_offers_buat_or_lihat_expense_report_and_program_marks_lebih_expense(): void
    {
        $kasbon = $this->kasbonPaid6();
        $row = fn () => $this->getJson('/pengajuan-biaya/data?tab=pengajuan')->assertOk()->json('data.0');
        $this->assertSame([true, null], [$row()['own'], $row()['id_expense_report']], 'Kasbon Paid milik sendiri ditawari Buat Expense Report [ER-FR-03]');
        $id = $this->report6($kasbon, '1', '80000');
        $this->assertSame([$id, 'menunggu'], [$row()['id_expense_report'], $row()['status_expense_report']]);

        $this->login6($this->finance6());
        $this->post('/expense-report/'.$id.'/setujui')->assertSessionHasNoErrors();
        $this->login6($this->root6);
        $this->get('/pengajuan-biaya/program/'.$this->program6)->assertOk()->assertInertia(fn ($p) => $p->where('budgets.fixed.lebih_expense', '30000.00')->where('budgets.fixed.aktual', '80000.00'));
    }
}
