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
<table width="100%"><tr>
    <td width="48%" style="vertical-align:bottom;">Telah Terima Dari<table width="100%"><tr><td style="{{ $abu }}{{ $sel }}height:18mm;">{{ $kepada }}</td></tr></table></td>
    <td width="4%"></td>
    <td style="vertical-align:bottom;"><div style="text-align:center;font-size:17pt;">KUITANSI</div>
        <table width="100%" style="{{ $abu }}"><tr><td width="35%" style="{{ $sel }}">Nomor</td><td style="{{ $sel }}">: {{ $invoice->no_kuitansi }}</td></tr>
            <tr><td style="{{ $sel }}">Tanggal</td><td style="{{ $sel }}">: {{ \Carbon\Carbon::parse($tgl)->locale('id')->translatedFormat('d M Y') }}</td></tr>
            <tr><td style="{{ $sel }}">Pembayaran</td><td style="{{ $sel }}">: IDR {{ $angka($nilai) }}</td></tr></table></td>
</tr></table>
<p>Untuk pembayaran faktur-faktur terhutang sebagai berikut :</p>
<table width="100%" style="border-collapse:collapse;"><thead><tr><th style="{{ $kepala }}">No. Faktur</th><th style="{{ $kepala }}">Tanggal</th><th style="{{ $kepala }}">Nilai Faktur</th><th style="{{ $kepala }}">Pembayaran</th></tr></thead>
    <tbody><tr><td style="{{ $sel }}">{{ $invoice->nomor }}</td><td align="center" style="{{ $sel }}">{{ $pdf->tgl($invoice->tanggal) }}</td><td align="center" style="{{ $sel }}">{{ $angka($nilai) }}</td><td align="center" style="{{ $sel }}">{{ $angka($nilai) }}</td></tr></tbody></table>
<table width="100%" style="margin-top:8mm;"><tr>
    <td width="55%" style="vertical-align:top;">Terbilang :<br><i>{{ ucfirst(\App\Support\Invoice::terbilang((string) $nilai) ?: 'nol') }} rupiah</i></td>
    <td style="vertical-align:top;"><table width="100%" style="{{ $abu }}"><tr><td style="{{ $sel }}">Faktur Dibayar</td><td align="right" style="{{ $sel }}">{{ $angka($nilai) }}</td></tr><tr><td style="{{ $sel }}">Lebih Bayar</td><td align="right" style="{{ $sel }}">0</td></tr></table></td>
</tr></table>
@else
<h3 style="text-align:center;margin:0;">KUITANSI</h3><div style="text-align:center;">({{ $invoice->no_kuitansi }})</div>
<table style="margin-top:4mm;"><tr><td style="{{ $sel }}"><b>Tanggal</b></td><td style="{{ $sel }}">: {{ $pdf->tgl($tgl) }}</td></tr><tr><td style="{{ $sel }}"><b>Kepada</b></td><td style="{{ $sel }}">: {{ $kepada }}</td></tr></table>
<p>Pelanggan yang terhormat,<br>Kami telah menerima pembayaran Anda dengan rincian sebagai berikut:</p>
<table style="margin-left:6mm;"><tr><td style="{{ $sel }}"><b>Jumlah pembayaran</b></td><td style="{{ $sel }}">: Rp. {{ $angka($nilai) }}</td></tr>
    <tr><td style="{{ $sel }}"><b>Keperluan</b></td><td style="{{ $sel }}">: Pembayaran invoice {{ $invoice->nomor }} · {{ $judul }} · {{ $pdf->rentang($p['tgl_mulai'], $p['tgl_selesai']) }}</td></tr></table>
<p style="margin-left:6mm;">Terima kasih atas kepercayaan Anda yang telah menggunakan layanan dari kami.</p>
@endif
@include('pdf.ttd-finance', ['nilai' => $nilai, 'nama' => $issuer['penanda_tangan'], 'kanan' => true])
