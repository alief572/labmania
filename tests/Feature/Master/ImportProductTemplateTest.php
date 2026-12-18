<?php

namespace Tests\Feature\Master;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Migrasi import Product dari template Excel. */
class ImportProductTemplateTest extends MasterTestCase
{
    private object $migration;

    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_11_18_090000_paket_produk_harga_mulai.php'))->up();
        $this->migration = require base_path('database/migrations/2027_01_12_090000_import_product_template.php');
    }

    private function seedMasters(): void
    {
        $names = [
            'ms_jenis_produk' => ['Pelatihan', 'Pelatihan dan Sertifikasi'],
            'ms_jenis_bidang' => ['ISO 17025', 'K3', 'Trainer'],
            'ms_varian_pelaksanaan' => ['In House Training', 'Workshop', 'Workshop Berbasis Kompetensi dan Sertifikasi'],
            'ms_jenis_sertifikasi' => ['Sertifikat Lisensi BSN', 'Sertifikat KAN ISO 29993', 'Sertifikat Labmania', 'Sertifikat LabMania dan BNSP'],
        ];
        foreach ($names as $table => $list) {
            foreach ($list as $i => $nama) {
                DB::table($table)->insert(['kode' => substr($table, 3, 2).$i, 'nama' => $nama, 'aktif' => 1, 'created_by' => 1, 'created_date' => now()]);
            }
        }
        $id = fn (string $t, string $n) => DB::table($t)->where('nama', $n)->value('id');
        DB::table('paket_produk')->insert([
            'nomor' => 'PC-004', 'judul' => 'Pemahaman Sistem Manajemen Laboratorium Sesuai SNI ISO/IEC 17025:2017', 'aktif' => 1, 'created_by' => 1, 'created_date' => now(),
            'id_jenis_produk' => $id('ms_jenis_produk', 'Pelatihan'), 'id_jenis_bidang' => $id('ms_jenis_bidang', 'ISO 17025'),
            'id_varian_pelaksanaan' => $id('ms_varian_pelaksanaan', 'Workshop'), 'id_jenis_sertifikasi' => $id('ms_jenis_sertifikasi', 'Sertifikat Lisensi BSN'),
        ]);
    }

    public function test_import_rerun_dan_rollback(): void
    {
        $this->seedMasters();
        $this->migration->up();
        $this->migration->up();

        $this->assertSame(153, DB::table('paket_produk')->count());
        $this->assertSame(9, DB::table('ms_jenis_bidang')->count());
        $this->assertSame(0, (int) DB::table('paket_produk')->where('nomor', 'PC-004')->value('aktif'));
        $this->assertSame(2000000, (int) DB::table('paket_produk')->where('nomor', 'WS001')->value('harga_mulai'));
        $this->assertFalse(DB::table('paket_produk')->where('nomor', 'TSAK020')->exists());
        $this->assertStringEndsWith(' Online', DB::table('paket_produk')->where('nomor', 'TSPS006-O')->value('judul'));

        $this->migration->down();

        $this->assertSame(['PC-004'], DB::table('paket_produk')->pluck('nomor')->all());
        $this->assertSame(1, (int) DB::table('paket_produk')->value('aktif'));
        $this->assertSame(3, DB::table('ms_jenis_bidang')->count());
    }

    public function test_pc023_kembar_tsk004_dinonaktifkan(): void
    {
        $this->seedMasters();
        $id = fn (string $t, string $n) => DB::table($t)->where('nama', $n)->value('id');
        DB::table('paket_produk')->insert([
            'nomor' => 'PC-023', 'judul' => 'Petugas K3 Laboratorium', 'aktif' => 1, 'created_by' => 1, 'created_date' => now(),
            'id_jenis_produk' => $id('ms_jenis_produk', 'Pelatihan dan Sertifikasi'), 'id_jenis_bidang' => $id('ms_jenis_bidang', 'K3'),
            'id_varian_pelaksanaan' => $id('ms_varian_pelaksanaan', 'Workshop Berbasis Kompetensi dan Sertifikasi'), 'id_jenis_sertifikasi' => $id('ms_jenis_sertifikasi', 'Sertifikat LabMania dan BNSP'),
        ]);
        $aktif = fn () => (int) DB::table('paket_produk')->where('nomor', 'PC-023')->value('aktif');

        $this->migration->up();
        $this->assertSame(0, $aktif());
        $this->assertTrue(DB::table('paket_produk')->where('nomor', 'TSK004')->where('aktif', 1)->exists());

        $this->migration->down();
        $this->assertSame(1, $aktif());
    }

    public function test_master_hilang_membatalkan_semua(): void
    {
        $this->seedMasters();
        DB::table('ms_jenis_sertifikasi')->where('nama', 'Sertifikat Labmania')->delete();

        try {
            $this->migration->up();
            $this->fail('Seharusnya gagal.');
        } catch (RuntimeException) {
        }

        $this->assertSame(1, DB::table('paket_produk')->count());
        $this->assertSame(1, (int) DB::table('paket_produk')->value('aktif'));
    }
}
