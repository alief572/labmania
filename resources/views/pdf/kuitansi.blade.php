{{-- Format Finance (IVC-FR-18). Nilai = Total invoice, bukan jumlah setelah potong pajak. --}}
@php
    $pdf = new \App\Support\QuotationPdf;
    $angka = fn ($v) => number_format((float) $v, 0, ',', '.');
    $q = $snapshot['quotation']; $p = $snapshot['program'];
    $pajak = (bool) $q['is_ppn'];
    $kepada = $q['tujuan'] === 'company' ? ($snapshot['company']['name_customer'] ?? $q['kepada_nama']) : $q['kepada_nama'];
    $tgl = $invoice->tanggal_bayar ?: $invoice->tanggal;
    $nilai = $invoice->total_tagihan;
    $judul = $snapshot['produk'][0]['judul'] ?? $snapshot['judul'];
    $sel = 'padding:1.5mm 2mm;vertical-align:top;';
    $abu = 'background-color:#E2E3E8;';
    $kepala = 'background-color:#173A5E;color:#ffffff;padding:2mm;';
@endphp
@if($pajak)
@php
    $tanggalPendek = fn ($iso, $format) => \Carbon\Carbon::parse($iso)->locale('id')->translatedFormat($format);
    $garis = '0.6mm solid #111';
    $isi = 'padding:1.5mm 1mm;vertical-align:top;';
    $th = 'background-color:#123A63;color:#ffffff;padding:3mm 1mm;font-weight:normal;';
    $td = 'padding:2mm 1mm 6mm;border-bottom:0.3mm solid #111;';
@endphp
{{-- mPDF: font tabel tidak diwarisi dari div pembungkus. --}}
<style>table, td, th, div, p { font-family: freesans; }</style>
<table width="100%" style="margin-top:4mm;border-collapse:collapse;"><tr>
    <td width="39%" style="vertical-align:bottom;padding:0 0 1mm 0.5mm;border-bottom:{{ $garis }};">Telah Terima Dari</td>
    <td width="16%"></td>
    <td width="45%" align="center" style="border-bottom:{{ $garis }};font-size:22pt;padding-bottom:1mm;">KUITANSI</td>
</tr><tr>
    <td style="vertical-align:top;"><table width="100%" style="background-color:#E2E3E8;border-collapse:collapse;"><tr><td height="22mm" style="{{ $isi }}">{{ $kepada }}</td></tr></table></td>
    <td></td>
    <td style="vertical-align:top;"><table width="100%" style="background-color:#E2E3E8;border-collapse:collapse;">
        @foreach(['Nomor' => $invoice->no_kuitansi, 'Tanggal' => $tanggalPendek($tgl, 'd M Y'), 'Pembayaran' => 'IDR &nbsp;&nbsp;&nbsp;&nbsp; '.$angka($nilai)] as $label => $teks)
            <tr><td width="26%" style="{{ $isi }}">{{ $label }}</td><td width="5%" style="{{ $isi }}">:</td><td style="{{ $isi }}">{!! $label === 'Pembayaran' ? $teks : e($teks) !!}</td></tr>
        @endforeach
    </table></td>
</tr></table>
<div style="margin:9mm 0 3mm 0.5mm;">Untuk pembayaran faktur-faktur terhutang sebagai berikut :</div>
<table width="100%" style="border-collapse:collapse;">
    <thead><tr><th width="29%" style="{{ $th }}">No. Faktur</th><th width="19%" style="{{ $th }}">Tanggal</th><th width="25%" style="{{ $th }}">Nilai Faktur</th><th width="27%" style="{{ $th }}">Pembayaran</th></tr></thead>
    <tbody><tr><td style="{{ $td }}">{{ $invoice->nomor }}</td><td align="center" style="{{ $td }}">{{ $tanggalPendek($invoice->tanggal, 'j M Y') }}</td><td align="center" style="{{ $td }}">{{ $angka($nilai) }}</td><td align="center" style="{{ $td }}">{{ $angka($nilai) }}</td></tr></tbody>
</table>
<div style="margin:1.5mm 0 0 0.5mm;">Terbilang:</div>
<div style="margin:2.5mm 0 0 0.5mm;font-size:10pt;font-style:italic;">{{ ucfirst(\App\Support\Invoice::terbilang((string) $nilai) ?: 'nol') }} rupiah</div>
<table width="35%" align="right" style="margin-top:3mm;background-color:#E2E3E8;border-collapse:collapse;border-top:0.4mm solid #111;border-bottom:0.4mm solid #111;">
    <tr><td style="{{ $isi }}">Faktur Dibayar</td><td align="right" style="{{ $isi }}">{{ $angka($nilai) }}</td></tr>
    <tr><td style="{{ $isi }}">Lebih Bayar</td><td align="right" style="{{ $isi }}">0</td></tr>
</table>
<div style="clear:both;height:18mm;"></div>
@include('pdf.ttd-finance', ['nilai' => $nilai, 'nama' => $issuer['penanda_tangan'], 'satuBaris' => true])
@else
<h3 style="text-align:center;margin:0;">KUITANSI</h3><div style="text-align:center;">({{ $invoice->no_kuitansi }})</div>
<table style="margin-top:4mm;"><tr><td style="{{ $sel }}"><b>Tanggal</b></td><td style="{{ $sel }}">: {{ $pdf->tgl($tgl) }}</td></tr><tr><td style="{{ $sel }}"><b>Kepada</b></td><td style="{{ $sel }}">: {{ $kepada }}</td></tr></table>
<p>Pelanggan yang terhormat,<br>Kami telah menerima pembayaran Anda dengan rincian sebagai berikut:</p>
<table style="margin-left:6mm;"><tr><td style="{{ $sel }}"><b>Jumlah pembayaran</b></td><td style="{{ $sel }}">: Rp. {{ $angka($nilai) }}</td></tr>
    <tr><td style="{{ $sel }}"><b>Keperluan</b></td><td style="{{ $sel }}">: Pembayaran invoice {{ $invoice->nomor }} · {{ $judul }} · {{ $pdf->rentang($p['tgl_mulai'], $p['tgl_selesai']) }}</td></tr></table>
<p style="margin-left:6mm;">Terima kasih atas kepercayaan Anda yang telah menggunakan layanan dari kami.</p>
@include('pdf.ttd-finance', ['nilai' => $nilai, 'nama' => $issuer['penanda_tangan'], 'kanan' => true])
@endif
