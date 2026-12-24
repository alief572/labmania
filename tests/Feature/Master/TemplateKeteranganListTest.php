<?php

namespace Tests\Feature\Master;

/** Modal Tambah Template Keterangan menampilkan pratinjau kode berikutnya (hanya baca, tidak menyimpan apa pun). */
class TemplateKeteranganListTest extends MasterTestCase
{
    public function test_modal_tambah_menerima_pratinjau_kode_berikutnya(): void
    {
        $this->login($this->admin());
        $this->get('/master/template-keterangan')->assertOk()->assertInertia(fn ($p) => $p->component('Master/TemplateKeterangan')->where('nextKode', 'TK-001'));

        // Membuka halaman tidak boleh membuat baris: kode yang sama tetap ditawarkan.
        $this->get('/master/template-keterangan')->assertInertia(fn ($p) => $p->where('nextKode', 'TK-001'));

        $this->post('/master/template-keterangan', ['kategori' => 'termasuk', 'teks' => 'Materi', 'berlaku_untuk' => 'semua', 'is_default' => true])->assertRedirect();
        $this->get('/master/template-keterangan')->assertInertia(fn ($p) => $p->where('nextKode', 'TK-002'));
    }
}
