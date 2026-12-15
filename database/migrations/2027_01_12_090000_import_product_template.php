<?php

use App\Support\CodeGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Import data Product dari "Template Upload Product.xlsx" (15-12-2026): 152 Product baru + Bidang yang belum ada.
 * Penyesuaian terhadap Excel: TSAK020 dilewati (kembar TSAK013), judul TSPS006-O diberi "Online",
 * typo "Penecamaran"/"Pertugas" diperbaiki, spasi berlebih dibuang.
 * Product lama yang kembar persis dengan baris Excel dinonaktifkan (lihat REPLACED); Master Program yang memakainya tidak berubah.
 * PC-023 hanya ada di sebagian server, karena itu dicocokkan juga dengan judulnya.
 * Baris buatan migrasi ditandai created_by NULL (dipakai down()).
 * db_labmania hanya diizinkan dengan ALLOW_DB_LABMANIA_MIGRATION=1 pada proses ini.
 */
return new class extends Migration
{
    /** nomor pengganti => [nomor lama, judul lama] */
    private const REPLACED = [
        'WS001' => ['PC-004', 'Pemahaman Sistem Manajemen Laboratorium Sesuai SNI ISO/IEC 17025:2017'],
        'TSK004' => ['PC-023', 'Petugas K3 Laboratorium'],
    ];

    public function up(): void
    {
        $this->guard();

        DB::transaction(function () {
            $now = now();
            $existing = DB::table('paket_produk')->pluck('nomor')->flip();

            foreach (self::REPLACED as $baru => [$lama, $judul]) {
                if (! $existing->has($baru)) {
                    DB::table('paket_produk')->where('nomor', $lama)->where('judul', $judul)->where('aktif', 1)->update(['aktif' => 0, 'updated_date' => $now]);
                }
            }

            foreach ($this->data() as [$produk, $varian, $sertifikat, $rows]) {
                $ids = [
                    'id_jenis_produk' => $this->master('ms_jenis_produk', $produk),
                    'id_varian_pelaksanaan' => $this->master('ms_varian_pelaksanaan', $varian),
                    'id_jenis_sertifikasi' => $this->master('ms_jenis_sertifikasi', $sertifikat),
                ];
                foreach ($rows as [$nomor, $bidang, $harga, $judul]) {
                    if ($existing->has($nomor)) {
                        continue;
                    }
                    $row = $ids + ['id_jenis_bidang' => $this->bidang($bidang)];
                    $dup = DB::table('paket_produk')->where('aktif', 1)->where($row)->whereRaw('LOWER(TRIM(judul)) = ?', [mb_strtolower($judul)])->value('nomor');
                    if ($dup !== null) {
                        throw new RuntimeException("$nomor kembar dengan Product aktif $dup. Tidak ada yang tersimpan.");
                    }
                    DB::table('paket_produk')->insert($row + ['nomor' => $nomor, 'judul' => $judul, 'harga_mulai' => $harga, 'aktif' => 1, 'created_date' => $now]);
                }
            }
        });
    }

    /** Hanya menghapus baris buatan migrasi yang belum disentuh atau dipakai. */
    public function down(): void
    {
        $this->guard();

        DB::transaction(function () {
            $rows = array_merge(...array_column($this->data(), 3));
            DB::table('paket_produk')->whereIn('nomor', array_column($rows, 0))->whereNull('created_by')->whereNull('updated_by')
                ->whereNotIn('id', DB::table('master_program')->select('id_paket_produk')->whereNotNull('id_paket_produk'))
                ->whereNotIn('id', DB::table('paket_produk_lingkup')->select('id_paket_produk'))
                ->delete();

            foreach (self::REPLACED as $baru => [$lama, $judul]) {
                if (! DB::table('paket_produk')->where('nomor', $baru)->exists()) {
                    DB::table('paket_produk')->where('nomor', $lama)->where('judul', $judul)->update(['aktif' => 1]);
                }
            }

            DB::table('ms_jenis_bidang')->whereIn('nama', array_unique(array_column($rows, 1)))->whereNull('created_by')
                ->whereNotIn('id', DB::table('paket_produk')->select('id_jenis_bidang'))
                ->whereNotIn('id', DB::table('ms_peserta')->select('id_jenis_bidang')->whereNotNull('id_jenis_bidang'))
                ->delete();
        });
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }

    private function master(string $table, string $nama): int
    {
        return (int) (DB::table($table)->where('nama', $nama)->value('id')
            ?? throw new RuntimeException("$table \"$nama\" tidak ditemukan."));
    }

    private function bidang(string $nama): int
    {
        return (int) (DB::table('ms_jenis_bidang')->where('nama', $nama)->value('id')
            ?? DB::table('ms_jenis_bidang')->insertGetId(['kode' => CodeGenerator::next('ms_jenis_bidang', 'JB'), 'nama' => $nama, 'aktif' => 1, 'created_date' => now()]));
    }

    /** [Produk, Varian, Sertifikat, [[nomor, Bidang, harga start from, judul], ...]] */
    private function data(): array
    {
        return [
            // Pelatihan dan Sertifikasi | Workshop Berbasis Kompetensi dan Sertifikasi | Sertifikat LabMania dan BNSP
            ['Pelatihan dan Sertifikasi', 'Workshop Berbasis Kompetensi dan Sertifikasi', 'Sertifikat LabMania dan BNSP', [
                ['TSM001', 'Managerial', 10000000, 'Kepala Laboratorium'],
                ['TSM002', 'Managerial', 10000000, 'Manajer Teknis'],
                ['TSM003', 'Managerial', 10000000, 'Manajer Mutu'],
                ['TSM004', 'Managerial', 10000000, 'Penyelia Jasa Pengujian Laboratorium'],
                ['TSM004-O', 'Managerial', 8500000, 'Penyelia Jasa Pengujian Laboratorium Online'],
                ['TSAM001', 'Analisis Mikrobiologi', 6500000, 'Analisis Pengujian Mikrobiologi'],
                ['TSAM001-O', 'Analisis Mikrobiologi', 5500000, 'Analisis Pengujian Mikrobiologi Online'],
                ['TSAM002', 'Analisis Mikrobiologi', 6500000, 'Laboran Laboratorium Mikrobiologi'],
                ['TSAM003', 'Analisis Mikrobiologi', 6500000, 'Teknisi Laboratorium Mikrobiologi'],
                ['TSLP001', 'Laboratorium Pendidikan', 8500000, 'Kepala Laboratorium Pendidikan'],
                ['TSLP002', 'Laboratorium Pendidikan', 6500000, 'Laboran Laboratorium Pendidikan'],
                ['TSLP003', 'Laboratorium Pendidikan', 6500000, 'Teknisi Laboratorium Pendidikan'],
                ['TSAK001', 'Analisis Kimia', 6500000, 'Analisis Kromatografi Cair (HPLC)'],
                ['TSAK002', 'Analisis Kimia', 6500000, 'Analisis Kromatografi Gas (GC)'],
                ['TSAK003', 'Analisis Kimia', 6500000, 'Analisis Spektrofotometri Uv Vis'],
                ['TSAK004', 'Analisis Kimia', 6500000, 'Analisis AAS'],
                ['TSAK005', 'Analisis Kimia', 6500000, 'Analisis Volumetri'],
                ['TSAK006', 'Analisis Kimia', 6500000, 'Analisis Gravimetri'],
                ['TSAK007', 'Analisis Kimia', 6500000, 'Analisis Volumetri dan Gravimetri'],
                ['TSAK008', 'Analisis Kimia', 6500000, 'Analisis Elektrokimia'],
                ['TSAK009', 'Analisis Kimia', 6500000, 'Analisis Proksimat'],
                ['TSAK010', 'Analisis Kimia', 6500000, 'Verifikasi Instrumen Kromatografi Cair (HPLC)'],
                ['TSAK011', 'Analisis Kimia', 6500000, 'Verifikasi Instrumen Kromatografi Gas (GC)'],
                ['TSAK012', 'Analisis Kimia', 6500000, 'Verifikasi Instrumen Spektrofotometer'],
                ['TSAK013', 'Analisis Kimia', 6500000, 'Validasi Metode Uji'],
                ['TSAK014', 'Analisis Kimia', 6500000, 'Operator Instrumen ICP-OES'],
                ['TSAK015', 'Analisis Kimia', 6500000, 'Operator Instrumen SEM'],
                ['TSAK016', 'Analisis Kimia', 6500000, 'Operator Instrumen Liquid Chromatography'],
                ['TSAK017', 'Analisis Kimia', 6500000, 'Analis Kimia'],
                ['TSAK017-O', 'Analisis Kimia', 5500000, 'Analis Kimia Online'],
                ['TSAK018', 'Analisis Kimia', 6500000, 'Laboran Laboratorium Kimia'],
                ['TSAK019', 'Analisis Kimia', 10000000, 'Teknisi Laboratorium Kimia'],
                ['TSK001', 'K3', 6500000, 'Petugas K3 (Umum)'],
                ['TSK001-O', 'K3', 5500000, 'Petugas K3 Online (Umum)'],
                ['TSK002', 'K3', 6500000, 'Ahli K3 (Umum)'],
                ['TSK002-O', 'K3', 5500000, 'Ahli K3 Online (Umum)'],
                ['TSK003', 'K3', 6500000, 'Penerapan K3 Laboratorium'],
                ['TSK003-O', 'K3', 5500000, 'Penerapan K3 Laboratorium Online'],
                ['TSK004', 'K3', 6500000, 'Petugas K3 Laboratorium'],
                ['TSK005', 'K3', 6500000, 'Ahli Muda K3 Kimia'],
                ['TSK005-O', 'K3', 5500000, 'Ahli Muda K3 Kimia Online'],
                ['TSK006', 'K3', 6500000, 'Penanganan dan Tanggap Darurat Bahan Kimia (Chemical Safety)'],
                ['TSK006-O', 'K3', 5500000, 'Penanganan dan Tanggap Darurat Bahan Kimia (Chemical Safety) Online'],
                ['TSK007', 'K3', 6500000, 'Penanganan dan Tanggap Darurat Limbah Bahan Berbahaya dan Beracun (B3)'],
                ['TSK007-O', 'K3', 5500000, 'Penanganan dan Tanggap Darurat Limbah Bahan Berbahaya dan Beracun (B3) Online'],
                ['TSPS001', 'Petugas Sampling', 6500000, 'Petugas Pengambilan Contoh Uji Air'],
                ['TSPS002', 'Petugas Sampling', 6500000, 'Petugas Pengambilan Contoh Uji Limbah B3'],
                ['TSPS003', 'Petugas Sampling', 6500000, 'Petugas Pengambilan Contoh Biologi Lingkungan'],
                ['TSPS004', 'Petugas Sampling', 6500000, 'Petugas Pengambilan Contoh Uji Emisi Sumber Tidak Bergerak'],
                ['TSPS005', 'Petugas Sampling', 6500000, 'Petugas Pengambilan Contoh Uji Udara Ambien dan Kebauan'],
                ['TSPS006', 'Petugas Sampling', 6500000, 'Petugas Pengambil Sampel Jasa Pengujian Laboratorium'],
                ['TSPS007', 'Petugas Sampling', 6500000, 'Petugas Pengambil Contoh Uji Pangan'],
                ['TSPS008', 'Petugas Sampling', 6500000, 'Petugas Pengambil/Penerima Sampel'],
                ['TSPS001-O', 'Petugas Sampling', 5500000, 'Petugas Pengambilan Contoh Uji Air Online'],
                ['TSPS002-O', 'Petugas Sampling', 5500000, 'Petugas Pengambilan Contoh Uji Limbah B3 Online'],
                ['TSPS003-O', 'Petugas Sampling', 5500000, 'Petugas Pengambilan Contoh Biologi Lingkungan Online'],
                ['TSPS004-O', 'Petugas Sampling', 5500000, 'Petugas Pengambilan Contoh Uji Emisi Sumber Tidak Bergerak Online'],
                ['TSPS005-O', 'Petugas Sampling', 5500000, 'Petugas Pengambilan Contoh Uji Udara Ambien dan Kebauan Online'],
                ['TSPS006-O', 'Petugas Sampling', 5500000, 'Petugas Pengambil Sampel Jasa Pengujian Laboratorium Online'],
                ['TSPL001', 'Pengelolaan Limbah', 8500000, 'Penanggung Jawab Operasional Pengelolaan Air Limbah (POPAL)'],
                ['TSPL002', 'Pengelolaan Limbah', 8500000, 'Penanggung Jawab Pengendalian Pencemaran Air (PPPA)'],
                ['TSPL003', 'Pengelolaan Limbah', 8500000, 'Penanggung Jawab Pengendalian Pencemaran Udara (PPPU)'],
                ['TSPL004', 'Pengelolaan Limbah', 8500000, 'Manajer Pengolahan Limbah B3 (PLB3)'],
                ['TSPL005', 'Pengelolaan Limbah', 8500000, 'Manajer Pemanfaatan Limbah B3 (PLB3)'],
                ['TSPL006', 'Pengelolaan Limbah', 8500000, 'Manajer Pengumpulan Limbah B3 (PLB3)'],
                ['TSPL007', 'Pengelolaan Limbah', 6500000, 'Operator Penyimpanan Limbah B3 (OPLB3)'],
                ['TSPL008', 'Pengelolaan Limbah', 8500000, 'Penanggungjawab Operasional Instalasi Pengendalian Pencemaran Udara (POIPPU)'],
                ['TSPL009', 'Pengelolaan Limbah', 8500000, 'Pemantauan dan Analisis Pengolahan Sampah/ Limbah Padat Non-B3'],
                ['TSPL001-O', 'Pengelolaan Limbah', 7500000, 'Penanggung Jawab Operasional Pengelolaan Air Limbah (POPAL) Online'],
                ['TSPL002-O', 'Pengelolaan Limbah', 7500000, 'Penanggung Jawab Pengendalian Pencemaran Air (PPPA) Online'],
                ['TSPL003-O', 'Pengelolaan Limbah', 7500000, 'Penanggung Jawab Pengendalian Pencemaran Udara (PPPU) Online'],
                ['TSPL004-O', 'Pengelolaan Limbah', 7500000, 'Manajer Pengolahan Limbah B3 (PLB3) Online'],
                ['TSPL005-O', 'Pengelolaan Limbah', 7500000, 'Manajer Pemanfaatan Limbah B3 (PLB3) Online'],
                ['TSPL006-O', 'Pengelolaan Limbah', 7500000, 'Manajer Pengumpulan Limbah B3 (PLB3) Online'],
                ['TSPL007-O', 'Pengelolaan Limbah', 5500000, 'Operator Penyimpanan Limbah B3 (OPLB3) Online'],
                ['TSPL008-O', 'Pengelolaan Limbah', 7500000, 'Penanggungjawab Operasional Instalasi Pengendalian Pencemaran Udara (POIPPU) Online'],
                ['TSPL009-O', 'Pengelolaan Limbah', 7500000, 'Pemantauan dan Analisis Pengolahan Sampah/ Limbah Padat Non-B3 Online'],
                ['TST001', 'Trainer', 6500000, 'Asisten Instruktur (Level III)'],
                ['TST002', 'Trainer', 7500000, 'Instruktur (Level IV)'],
                ['TST003', 'Trainer', 7500000, 'Instruktur Senior (Level V)'],
            ]],
            // Pelatihan | Workshop | Sertifikat Lisensi BSN
            ['Pelatihan', 'Workshop', 'Sertifikat Lisensi BSN', [
                ['WS001', 'ISO 17025', 2000000, 'Pemahaman Sistem Manajemen Laboratorium Sesuai SNI ISO/IEC 17025:2017'],
                ['WS002', 'ISO 17025', 2000000, 'Penyusunan Dokumen Sistem Manajemen Laboratorium Sesuai SNI ISO/IEC 17025:2017'],
                ['WS003', 'ISO 17025', 3000000, 'Audit Internal SNI ISO/IEC 17025:2017 Berbasis SNI ISO 19011:2018'],
                ['WS005', 'ISO 17025', 2000000, 'Validasi dan Verifikasi Metode Pengujian Mikrobiologi'],
                ['WS006', 'ISO 17025', 3000000, 'Estimasi Ketidakpastian Pengujian Mikrobiologi'],
                ['WS007', 'ISO 17025', 2000000, 'Validasi dan Verifikasi Metode Pengujian Kimia'],
                ['WS008', 'ISO 17025', 3000000, 'Estimasi Ketidakpastian Pengujian Kimia'],
                ['WS001-O', 'ISO 17025', 1800000, 'Pemahaman Sistem Manajemen Laboratorium Sesuai SNI ISO/IEC 17025:2017 Online'],
                ['WS002-O', 'ISO 17025', 1800000, 'Penyusunan Dokumen Sistem Manajemen Laboratorium Sesuai SNI ISO/IEC 17025:2017 Online'],
                ['WS003-O', 'ISO 17025', 3000000, 'Audit Internal SNI ISO/IEC 17025:2017 Berbasis SNI ISO 19011:2018 Online'],
                ['WS004-O', 'ISO 17025', 3500000, 'Interpretasi Sertifikat Hasil Kalibrasi Online'],
                ['WS005-O', 'ISO 17025', 1800000, 'Validasi dan Verifikasi Metode Pengujian Mikrobiologi Online'],
                ['WS006-O', 'ISO 17025', 3000000, 'Estimasi Ketidakpastian Pengujian Mikrobiologi Online'],
                ['WS007-O', 'ISO 17025', 1800000, 'Validasi dan Verifikasi Metode Pengujian Kimia Online'],
                ['WS008-O', 'ISO 17025', 3000000, 'Estimasi Ketidakpastian Pengujian Kimia Online'],
            ]],
            // Pelatihan | Workshop | Sertifikat Labmania
            ['Pelatihan', 'Workshop', 'Sertifikat Labmania', [
                ['WS004', 'ISO 17025', 4500000, 'Interpretasi Sertifikat Hasil Kalibrasi'],
            ]],
            // Pelatihan | Workshop | Sertifikat KAN ISO 29993
            ['Pelatihan', 'Workshop', 'Sertifikat KAN ISO 29993', [
                ['WS009', 'Managerial', 7000000, 'Kepala Laboratorium Berbasis Kompetensi'],
                ['WS010', 'Managerial', 7000000, 'Manajer Mutu Berbasis Kompetensi'],
                ['WS011', 'Managerial', 7000000, 'Manajer Teknis Berbasis Kompetensi'],
                ['WS012', 'K3', 4500000, 'Petugas K3 Laboratorium Berbasis Kompetensi'],
                ['WS013', 'Analisis Kimia', 4500000, 'Analis Spektrofotometri UV-VIS Berbasis Kompetensi'],
                ['WS014', 'Analisis Kimia', 4500000, 'Analis AAS Berbasis Kompetensi'],
                ['WS015', 'Petugas Sampling', 4500000, 'Petugas Pengambil Contoh Uji Air Berbasis Kompetensi'],
                ['WS016', 'Petugas Sampling', 4500000, 'Petugas Pengambil Contoh Uji Udara Berbasis Kompetensi'],
                ['WS017', 'Analisis Mikrobiologi', 4500000, 'Analis Mikrobiologi Berbasis Kompetensi'],
                ['WS018', 'Analisis Mikrobiologi', 4500000, 'Laboran Mikrobiologi Berbasis Kompetensi'],
                ['WS019', 'Analisis Kimia', 4500000, 'Laboran Kimia Berbasis Kompetensi'],
                ['WS020', 'ISO 17025', 4500000, 'SNI ISO 22000:2018 (sistem manajemen keamanan pangan)'],
                ['WS021', 'ISO 17025', 4500000, 'SNI ISO 9001:2015 (sistem manajemen mutu)'],
                ['WS022', 'ISO 17025', 4500000, 'Kaji Ulang Manajemen Sesuai SNI ISO/IEC 17025:2017'],
                ['WS023', 'ISO 17025', 4500000, 'Penjaminan Mutu Pada Pengujian Mikrobiologi'],
                ['WS024', 'ISO 17025', 4500000, 'Penjaminan Mutu Pada Pengujian Kimia'],
                ['WS025', 'ISO 17025', 4500000, 'Uji Banding Pada Pengujian Kimia'],
                ['WS026', 'Analisis Kimia', 4500000, 'Analisis HPLC Berbasis Kompetensi'],
                ['WS027', 'K3', 4500000, 'Personil K3 Umum Berbasis Kompetensi'],
                ['WS028', 'Analisis Kimia', 4500000, 'Teknisi Laboratorium Kimia Berbasis Kompetensi'],
                ['WS029', 'Analisis Mikrobiologi', 4500000, 'Teknisi Laboratorium Mikrobiologi Berbasis Kompetensi'],
                ['WS030', 'Petugas Sampling', 4500000, 'Petugas Pengambil Contoh Uji Udara Ambien dan Kebauan Berbasis Kompetensi'],
                ['WS031', 'Petugas Sampling', 4500000, 'Petugas Pengambil Contoh Uji Udara Emisi Sumber Tidak Bergerak Berbasis Kompetensi'],
                ['WS032', 'Analisis Kimia', 4500000, 'Analisis Proksimat Berbasis Kompetensi'],
                ['WS033', 'Pengelolaan Limbah', 4500000, 'Penanggung Jawab Pengendalian Pencemaran Air (PPPA) Berbasis Kompetensi'],
                ['WS034', 'Analisis Kimia', 4500000, 'Analis Kimia Berbasis Kompetensi'],
                ['WS035', 'K3', 4500000, 'Penerapan K3 Laboratorium Berbasis Kompetensi'],
                ['WS036', 'Managerial', 4500000, 'Penyelia Laboratorium Berbasis Kompetensi'],
                ['WS037', 'Analisis Kimia', 4500000, 'Analisis Gas Chromatography (GC) Berbasis Kompetensi'],
                ['WS038', 'Pengelolaan Limbah', 4500000, 'Penanggung Jawab Operasional Pengolahan Air Limbah (POPAL) Berbasis Kompetensi'],
                ['WS039', 'Analisis Kimia', 4500000, 'Analis Volumetri Berbasis Kompetensi'],
                ['WS040', 'Petugas Sampling', 4500000, 'Petugas Pengambil Sampel Laboratorium Berbasis Kompetensi'],
            ]],
            // Pelatihan | In House Training | Sertifikat KAN ISO 29993
            ['Pelatihan', 'In House Training', 'Sertifikat KAN ISO 29993', [
                ['IHT001', 'ISO 17025', 20000000, 'Pemahaman Sistem Manajemen Laboratorium Sesuai SNI ISO/IEC 17025:2017'],
                ['IHT002', 'ISO 17025', 20000000, 'Penyusunan Dokumen Sistem Manajemen Laboratorium Sesuai SNI ISO/IEC 17025:2017'],
                ['IHT003', 'ISO 17025', 20000000, 'Audit Internal SNI ISO/IEC 17025:2017 Berbasis SNI ISO 19011:2018'],
                ['IHT004', 'ISO 17025', 20000000, 'Interpretasi Sertifikat Hasil Kalibrasi'],
                ['IHT005', 'ISO 17025', 20000000, 'Validasi dan Verifikasi Metode Pengujian Mikrobiologi'],
                ['IHT006', 'ISO 17025', 20000000, 'Estimasi Ketidakpastian Pengujian Mikrobiologi'],
                ['IHT007', 'ISO 17025', 20000000, 'Validasi dan Verifikasi Metode Pengujian Kimia'],
                ['IHT008', 'ISO 17025', 20000000, 'Estimasi Ketidakpastian Pengujian Kimia'],
                ['IHT001-O', 'ISO 17025', 18000000, 'Pemahaman Sistem Manajemen Laboratorium Sesuai SNI ISO/IEC 17025:2017 Online'],
                ['IHT002-O', 'ISO 17025', 18000000, 'Penyusunan Dokumen Sistem Manajemen Laboratorium Sesuai SNI ISO/IEC 17025:2017 Online'],
                ['IHT003-O', 'ISO 17025', 18000000, 'Audit Internal SNI ISO/IEC 17025:2017 Berbasis SNI ISO 19011:2018 Online'],
                ['IHT004-O', 'ISO 17025', 18000000, 'Interpretasi Sertifikat Hasil Kalibrasi Online'],
                ['IHT005-O', 'ISO 17025', 18000000, 'Validasi dan Verifikasi Metode Pengujian Mikrobiologi Online'],
                ['IHT006-O', 'ISO 17025', 18000000, 'Estimasi Ketidakpastian Pengujian Mikrobiologi Online'],
                ['IHT007-O', 'ISO 17025', 18000000, 'Validasi dan Verifikasi Metode Pengujian Kimia Online'],
                ['IHT008-O', 'ISO 17025', 18000000, 'Estimasi Ketidakpastian Pengujian Kimia Online'],
            ]],
            // Pelatihan | In House Training | Sertifikat Labmania
            ['Pelatihan', 'In House Training', 'Sertifikat Labmania', [
                ['IHT009', 'ISO 17025', 20000000, 'Analisis Risiko dan Peluang Sesuai ISO/IEC 17025:2017'],
                ['IHT010', 'ISO 17025', 20000000, 'Penjaminan Mutu Pada Pengujian Mikrobiologi / QC'],
                ['IHT011', 'ISO 17025', 20000000, 'Uji Banding Pada Pengujian Kimia; Persiapan, Pelaksanaan dan Interpretasi Hasil'],
                ['IHT012', 'ISO 17025', 20000000, 'Kaji Ulang Manajemen'],
                ['IHT013', 'ISO 17025', 20000000, 'Teknik Kalibrasi dan Pengecekan Antara Temperatur Enclosure'],
                ['IHT014', 'ISO 17025', 20000000, 'Teknik Kalibrasi dan Pengecekan Antara Massa dan Volume'],
                ['IHT015', 'ISO 17025', 20000000, 'Interpretasi Hasil Kalibrasi Alat Ukur Laboratorium'],
                ['IHT016', 'ISO 17025', 20000000, 'Teknik Kalibrasi Anak Timbangan dan Timbangan Analitik'],
            ]],
        ];
    }
};
