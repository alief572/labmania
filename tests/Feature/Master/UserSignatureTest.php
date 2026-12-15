<?php

namespace Tests\Feature\Master;

use App\Support\QuotationPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;

/** [KRL-9] Tanda tangan sales diunggah sekali per user di Master User dan dipakai di PDF Penawaran. */
class UserSignatureTest extends MasterTestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_06_090000_pr_departemen.php'))->up();
        (require base_path('database/migrations/2026_12_17_120000_departemen_divisi_deskripsi.php'))->up();
        $this->root = storage_path('framework/testing/ttd-'.bin2hex(random_bytes(6)));
        mkdir($this->root, 0777, true);
        config(['labmania.document_root' => $this->root, 'labmania.legacy_document_root' => null]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root.'/uploads/user_ttd/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->root.'/uploads/user_ttd');
        @rmdir($this->root.'/uploads');
        @rmdir($this->root);
        parent::tearDown();
    }

    private function payload(array $over = []): array
    {
        return $over + ['nama' => 'Sales Uji', 'id_group' => 2];
    }

    private function writePng(string $path): void
    {
        $image = imagecreatetruecolor(60, 20);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagepng($image, $path);
    }

    private function stored(): array
    {
        return array_map('basename', glob($this->root.'/uploads/user_ttd/*') ?: []);
    }

    public function test_unggah_tanda_tangan_tersimpan_privat_dengan_nama_acak_dan_tidak_bocor_di_daftar(): void
    {
        $this->login($this->admin())->post('/master/user', $this->payload(['ttd' => UploadedFile::fake()->image('ttd-saya.png', 300, 120)]))->assertSessionHasNoErrors();
        $row = DB::table('ms_user_karyawan')->first();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $row->ttd_file, 'Nama klien tidak dipercaya');
        $this->assertSame([$row->ttd_file], $this->stored());

        $json = $this->getJson('/master/user/data')->assertOk()->assertJsonPath('data.0.ada_ttd', 1);
        $this->assertStringNotContainsString($row->ttd_file, $json->getContent(), 'Nama berkas tidak dikirim ke daftar');
    }

    public function test_tipe_dan_ukuran_ditolak_dan_user_tidak_tersimpan(): void
    {
        $admin = $this->login($this->admin());
        $admin->post('/master/user', $this->payload(['ttd' => UploadedFile::fake()->createWithContent('ttd.pdf', '%PDF-1.4 uji')]))->assertSessionHasErrors('ttd');
        $admin->post('/master/user', $this->payload(['ttd' => UploadedFile::fake()->image('besar.png')->size(2048)]))->assertSessionHasErrors('ttd');
        $this->assertSame(0, DB::table('ms_user_karyawan')->count());
        $this->assertSame([], $this->stored());
    }

    public function test_ganti_membuang_berkas_lama_edit_tanpa_berkas_menyimpannya_dan_hapus_mengosongkan(): void
    {
        $this->login($this->admin())->post('/master/user', $this->payload(['ttd' => UploadedFile::fake()->image('a.png')]))->assertSessionHasNoErrors();
        $id = (int) DB::table('ms_user_karyawan')->value('id');
        $first = DB::table('ms_user_karyawan')->value('ttd_file');

        $this->put("/master/user/$id", $this->payload(['nama' => 'Sales Uji 2']))->assertSessionHasNoErrors();
        $this->assertSame($first, DB::table('ms_user_karyawan')->value('ttd_file'), 'Tanpa berkas baru, tanda tangan tetap');

        $this->put("/master/user/$id", $this->payload(['ttd' => UploadedFile::fake()->image('b.jpg')]))->assertSessionHasNoErrors();
        $second = DB::table('ms_user_karyawan')->value('ttd_file');
        $this->assertNotSame($first, $second);
        $this->assertMatchesRegularExpression('/\.jpg$/', $second);
        $this->assertSame([$second], $this->stored(), 'Berkas lama dibuang');

        $this->put("/master/user/$id", $this->payload(['hapus_ttd' => true]))->assertSessionHasNoErrors();
        $this->assertNull(DB::table('ms_user_karyawan')->value('ttd_file'));
        $this->assertSame([], $this->stored());
    }

    public function test_unduh_hanya_pemilik_akun_atau_pemegang_hak_master_user(): void
    {
        $owner = $this->account('pemilik');
        $other = $this->account('lain');
        mkdir($this->root.'/uploads/user_ttd', 0777, true);
        $this->writePng($this->root.'/uploads/user_ttd/'.str_repeat('a', 32).'.png');
        $id = DB::table('ms_user_karyawan')->insertGetId(['kode' => 'USR-900', 'nama' => 'Pemilik', 'id_user' => $owner->id_user, 'ttd_file' => str_repeat('a', 32).'.png', 'aktif' => 1]);

        $this->login($owner)->get("/documents/ttd/$id")->assertOk();
        $this->login($other)->get("/documents/ttd/$id")->assertForbidden();
        $this->allow($other, 'master_data.users', 'lihat');
        $this->get("/documents/ttd/$id?preview=1")->assertOk();

        DB::table('ms_user_karyawan')->where('id', $id)->update(['ttd_file' => '../../x.png']);
        $this->login($owner)->get("/documents/ttd/$id")->assertNotFound();
    }

    public function test_pdf_memakai_tanda_tangan_yang_sah_dan_kosong_bila_tidak_ada_atau_tidak_sah(): void
    {
        $signature = new ReflectionMethod(QuotationPdf::class, 'signature');
        mkdir($this->root.'/uploads/user_ttd', 0777, true);
        $name = str_repeat('b', 32).'.png';
        $this->writePng($this->root.'/uploads/user_ttd/'.$name);

        $this->assertStringStartsWith('data:image/png;base64,', $signature->invoke(null, $name));
        $this->assertNull($signature->invoke(null, null), 'Belum diunggah: blok kosong untuk tanda tangan basah');
        $this->assertNull($signature->invoke(null, 'tidak-ada.png'));
        $this->assertStringStartsWith('data:image/png;base64,', $signature->invoke(null, '../../'.$name), 'Hanya nama berkas yang dipakai, folder dikunci');
    }

    public function test_preview_dokumen_mengizinkan_gambar_data_uri_agar_tanda_tangan_tampil(): void
    {
        $html = view('pdf.document-preview', ['header' => '', 'styles' => '', 'pages' => [['body' => '<img src="data:image/png;base64,AAAA">', 'footer' => '']]])->render();

        $this->assertMatchesRegularExpression('/Content-Security-Policy"[^>]*img-src data:(?!.*https?:)/', $html);
        $this->assertStringNotContainsString("img-src *", $html);
        $this->assertStringContainsString('default-src \'none\'', $html);
    }
}
