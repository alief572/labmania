<?php

namespace Tests\Feature\Master;

use Illuminate\Support\Facades\DB;

/** Modal Tambah Peserta, Company, Master Rate, Template Konfirmasi, dan Trainer menampilkan kode berikutnya (hanya baca). */
class KodeBerikutnyaTest extends MasterTestCase
{
    public function test_halaman_membawa_pratinjau_kode_tanpa_membuat_baris(): void
    {
        $this->login($this->admin());
        $cek = [
            '/master/peserta' => ['Master/Peserta', 'PS-001', 'ms_peserta'],
            '/master/company' => ['Master/Company', 'CO-001', 'master_customer'],
            '/master/rate/fixed' => ['Master/Rate', 'FC-001', 'ms_rate'],
            '/master/rate/variable' => ['Master/Rate', 'VC-001', 'ms_rate'],
            '/master/template-konfirmasi' => ['Master/TemplateKonfirmasi', 'KF-001', 'ms_template_konfirmasi'],
            '/master/trainer' => ['Master/Trainer', 'TR-001', 'ms_trainer'],
        ];
        foreach ($cek as $url => [$komponen, $kode, $tabel]) {
            $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->component($komponen)->where('nextKode', $kode));
            // Dibuka dua kali: kode yang sama, dan tidak ada baris yang tercipta.
            $this->get($url)->assertInertia(fn ($p) => $p->where('nextKode', $kode));
            $this->assertSame(0, DB::table($tabel)->count(), $tabel);
        }
    }
}
