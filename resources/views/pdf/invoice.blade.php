{{-- Format Finance Berpajak / Non Pajak (IVC-FR-15). Semua nilai dari data invoice tersimpan dan snapshot, bukan master terbaru. --}}
@php
    $pdf = new \App\Support\QuotationPdf;
    $angka = fn ($v) => number_format((float) $v, 0, ',', '.');
    $q = $snapshot['quotation']; $p = $snapshot['program']; $t = $snapshot['termin'] ?? null;
    $pajak = (bool) $q['is_ppn'];
    $kepada = $q['tujuan'] === 'company' ? ($snapshot['company']['name_customer'] ?? $q['kepada_nama']) : $q['kepada_nama'];
    $pembeli = $snapshot['pembeli'] ?? ['alamat' => $q['alamat'], 'jenis' => 'NPWP', 'nomor' => $snapshot['company']['npwp'] ?? ''];
    $produk = $snapshot['produk'][0] ?? [];
    $judul = $produk['judul'] ?? $snapshot['judul'];
    $jenis = $produk['jenis'] ?? '';
    $item = $jenis !== '' && ! str_starts_with(mb_strtolower($judul), mb_strtolower($jenis)) ? $jenis.' - '.$judul : $judul;
    // All-in satu baris; per peserta qty x harga. Termin atau selisih pembulatan: satu baris senilai penjualan.
    $allin = $q['skema_harga'] === 'allin';
    $n = count($snapshot['peserta']);
    $jumlah = $allin ? 1 : $n;
    $diskon = (int) round((float) $q['diskon']) * ($allin ? 1 : $n);
    $harga = $allin ? (int) $invoice->penjualan + $diskon : (int) round((float) $q['harga_peserta']);
    if ($invoice->termin_ke || $harga * $jumlah - $diskon !== (int) $invoice->penjualan) {
        [$jumlah, $harga, $diskon] = [1, (int) $invoice->penjualan, 0];
    }
    $sub = $harga * $jumlah;
    $tanggal = $pajak ? \Carbon\Carbon::parse($invoice->tanggal)->locale('id')->translatedFormat('d M Y') : $pdf->tgl($invoice->tanggal);
    $wapu = $pajak && $invoice->perlakuan_ppn === 'WAPU' && $invoice->ppn > 0;
    // PPh 23 hanya informasi di cetak: 2% x penjualan (sesudah diskon), tidak mengurangi Jumlah Dibayar, piutang, atau jurnal.
    $pph = $pajak && $q['tujuan'] === 'company' && $invoice->perlakuan_ppn !== 'NONPKP' ? (int) round($invoice->penjualan * 0.02) : 0;
    $subjek = 'Bukti Pembayaran – '.$invoice->nomor;
    $tempo = $pajak ? \Carbon\Carbon::parse($invoice->tgl_jatuh_tempo)->locale('id')->translatedFormat('d M Y') : $pdf->tgl($invoice->tgl_jatuh_tempo);
    $garis = '0.3mm solid #111';
    $kotak = 'border:'.$garis.';';
    $sel = 'padding:1.2mm 1mm;vertical-align:top;';
    $jp = (int) ($p['jam_pembelajaran'] ?? 0);
    $deskripsi = ['Durasi' => $p['durasi_hari'].' hari'.($jp ? ' ('.$jp.' JP)' : ''), 'Tanggal' => $pdf->rentang($p['tgl_mulai'], $p['tgl_selesai']), 'Waktu' => $p['waktu'], 'Tempat' => $p['lokasi']];
    if ($q['tujuan'] !== 'company' || ! $allin) {
        $deskripsi['Nama Peserta'] = collect($snapshot['peserta'])->pluck('nama')->implode(', ');
    }
@endphp
{{-- mPDF: font tabel tidak diwarisi dari div pembungkus. --}}
<style>table, td, th, div { font-family: freesans; }</style>
<div style="font-family:freesans;">
<div style="text-align:center;font-size:15pt;font-weight:bold;margin:0 0 6mm;">Invoice Letter</div>
<table width="100%" style="{{ $kotak }}border-collapse:collapse;">
    <tr><td width="12%" style="{{ $sel }}"><b>Tanggal</b></td><td width="39%" style="{{ $sel }}">: {{ $tanggal }}</td>
        <td @unless(! $pajak) rowspan="2" @endunless width="14%" style="{{ $sel }}border-left:{{ $garis }};vertical-align:middle;white-space:nowrap;"><b>{{ $pajak ? 'Jatuh Tempo' : 'No Penawaran' }}</b></td>
        <td @unless(! $pajak) rowspan="2" @endunless style="{{ $sel }}vertical-align:middle;">: {{ $pajak ? $tempo : $q['nomor'] }}</td></tr>
    <tr><td style="{{ $sel }}border-top:{{ $garis }};"><b>No Invoice</b></td><td style="{{ $sel }}border-top:{{ $garis }};">: {{ $invoice->nomor }}</td>
        @unless($pajak)<td style="{{ $sel }}border-left:{{ $garis }};border-top:{{ $garis }};"><b>No PO/SPK</b></td><td style="{{ $sel }}border-top:{{ $garis }};">: {{ $snapshot['so']['nomor'] }}</td>@endunless</tr>
    @if($pajak)
    <tr><td colspan="4" height="20mm" style="{{ $sel }}border-top:{{ $garis }};"><b>Penagihan Kepada :</b><br><div style="margin-top:1.5mm;">{{ $kepada }}</div></td></tr>
    @else
    <tr><td colspan="2" style="{{ $sel }}border-top:{{ $garis }};"><b>Penagihan Kepada :</b></td><td style="{{ $sel }}border-left:{{ $garis }};border-top:{{ $garis }};white-space:nowrap;"><b>Jatuh Tempo</b></td><td style="{{ $sel }}border-top:{{ $garis }};">: {{ $tempo }}</td></tr>
    <tr><td colspan="4" height="14mm" style="{{ $sel }}">{{ $kepada }}</td></tr>
    @endif
</table>
@if($pajak)
<table width="100%" style="margin-top:4mm;border-collapse:collapse;"><tr>
    <td width="17%" style="{{ $kotak }}{{ $sel }}white-space:nowrap;"><b>No Penawaran :</b></td><td width="32%" style="{{ $kotak }}{{ $sel }}">{{ $q['nomor'] }}</td><td width="2%"></td>
    <td width="14%" style="{{ $kotak }}{{ $sel }}white-space:nowrap;"><b>No PO/SPK :</b></td><td width="35%" style="{{ $kotak }}{{ $sel }}">{{ $snapshot['so']['nomor'] }}</td>
</tr></table>
@endif
<table width="100%" style="margin-top:1.5mm;border-collapse:collapse;border-top:{{ $garis }};">
    <thead><tr>
        @foreach(['No.' => [5, 'center'], 'No. Cat' => [9, 'center'], 'Item' => [23, 'center'], 'Deskripsi' => [29, 'center'], 'Jumlah' => [8, 'center'], 'Harga Satuan' => [12, 'right'], 'Total Harga' => [14, 'right']] as $h => [$lebar, $rata])
            <th width="{{ $lebar }}%" align="{{ $rata }}" style="padding:1mm 0.5mm;border-bottom:{{ $garis }};vertical-align:bottom;white-space:nowrap;font-size:{{ $h === 'Harga Satuan' ? '7.5pt' : '9pt' }};">{{ $h }}</th>
        @endforeach
    </tr></thead>
    <tbody><tr>
        <td align="center" style="{{ $sel }}">1</td><td align="center" style="{{ $sel }}">{{ $produk['nomor'] ?? '-' }}</td><td style="{{ $sel }}">{{ $item }}</td>
        <td style="{{ $sel }}">
            <table style="border-collapse:collapse;">
                @foreach($deskripsi as $label => $nilai)
                    <tr><td style="vertical-align:top;white-space:nowrap;">{{ $label }}</td><td style="vertical-align:top;padding:0 1mm;">:</td><td style="vertical-align:top;">{{ $nilai }}</td></tr>
                @endforeach
            </table>
            @if($invoice->termin_ke)Termin : {{ $invoice->termin_ke }}{{ ! empty($t['dari']) ? ' dari '.$t['dari'] : '' }}{{ ! empty($t['keterangan']) ? ' ('.$t['keterangan'].')' : '' }}@endif</td>
        <td align="center" style="{{ $sel }}">{{ $jumlah }}</td><td align="right" style="{{ $sel }}">{{ $angka($harga) }}</td><td align="right" style="{{ $sel }}">{{ $angka($sub) }}</td>
    </tr></tbody>
</table>
@php
    $baris = $pajak
        ? ['Sub Total (DPP)' => $angka($sub), 'Diskon' => $diskon ? '-'.$angka($diskon) : '0', 'PPN' => $angka($invoice->ppn), ...($pph ? ['PPh 23' => $angka($pph)] : []), 'Biaya Lain-lain' => $angka($invoice->biaya_lain), 'Total (DPP+PPN)' => $angka($invoice->total_tagihan), 'Jumlah Dibayar' => $angka($invoice->piutang)]
        : ['Sub Total' => 'Rp '.$angka($sub), 'Diskon' => $diskon ? '-'.$angka($diskon) : '0', 'PPN 11% (11%)' => '0', 'Biaya Lain-Lain' => $angka($invoice->biaya_lain), 'Total' => 'Rp '.$angka($invoice->total_tagihan)];
@endphp
<table width="100%" style="margin-top:5mm;border-collapse:collapse;page-break-inside:avoid;"><tr>
    <td width="66%" style="vertical-align:top;border-top:{{ $garis }};padding:1mm 4mm 0 0.5mm;font-size:7pt;"><b style="font-size:9pt;">Keterangan</b>
        @php
            $catatan = [];
            if ($pajak) {
                $catatan[] = 'Pembayaran dilakukan melalui transfer ke '.$issuer['bank'].' no rek '.$issuer['rekening'].' atas nama '.$issuer['atas_nama'].'.';
                if ($wapu) {
                    $catatan[] = 'Nilai JUMLAH DIBAYAR adalah nilai yang sudah dipotong pajak PPN 11%. Pajak tersebut wajib dibayarkan oleh customer ke negara. Bukti potong dan setor pajak tersebut harap dikirimkan ke LabMania Indonesia melalui email atau WhatsApp.';
                }
                if ($invoice->perlakuan_ppn === 'KB') {
                    $catatan[] = 'PPN tidak dipungut (Kawasan Berikat).';
                }
                if ($pph) {
                    $catatan[] = 'PPh 23 hanya sebagai informasi dan tidak mengurangi Jumlah Dibayar.';
                }
                $catatan[] = 'Bukti pembayaran'.($wapu ? ' dan bukti pajak' : '').' harap dikirimkan melalui nomor WhatsApp '.($issuer['wa'] ?? '').' atau email '.($issuer['email'] ?? '').' dengan subject email '.$subjek.'.';
            } else {
                $catatan[] = 'Pembayaran dilakukan melalui transfer ke '.($issuer['rekening_non_pajak'] ?? '');
                $catatan[] = 'Bukti pembayaran harap dikirimkan melalui nomor WhatsApp '.($issuer['wa'] ?? '').' atau email '.($issuer['email'] ?? '').' dengan subject '.$subjek;
            }
            if ($invoice->keterangan_tambahan) {
                $catatan[] = $invoice->keterangan_tambahan;
            }
        @endphp
        @foreach($catatan as $teks)<br><br>{{ $loop->iteration }}. {!! nl2br(e($teks)) !!}@endforeach
    </td>
    <td width="34%" style="vertical-align:top;"><table width="100%" style="{{ $kotak }}border-collapse:collapse;">
        @foreach($baris as $label => $nilai)
            <tr><td style="padding:2mm 1mm;border-bottom:{{ $garis }};{{ $loop->last ? 'font-weight:bold;' : '' }}">{{ $label }}</td><td align="right" style="padding:2mm 1mm;border-bottom:{{ $garis }};{{ $loop->last ? 'font-weight:bold;' : '' }}">{{ $nilai }}</td></tr>
        @endforeach
    </table></td>
</tr></table>
@if($pajak)
<table width="61%" style="{{ $kotak }}margin-top:3mm;border-collapse:collapse;page-break-inside:avoid;"><tr><td height="22mm" style="{{ $sel }}font-size:7.5pt;"><b>Data Pembeli :</b><br><div style="margin-top:2mm;">{{ ($pembeli['nama'] ?? '') ?: $kepada }}<br>{{ $pembeli['alamat'] ?: '-' }}<br>{{ $pembeli['jenis'] }} : {{ $pembeli['nomor'] ?: '-' }}</div></td></tr></table>
@endif
@include('pdf.ttd-finance', ['nilai' => $invoice->total_tagihan, 'pembuat' => $pembuat, 'kompak' => true])
</div>
