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
    $subjek = 'Bukti Pembayaran ('.$judul.') - ('.$kepada.')';
    $kotak = 'border:0.3mm solid #111;';
    $sel = 'padding:1mm 1.5mm;vertical-align:top;';
@endphp
<h3 style="text-align:center;margin:0 0 4mm;">Invoice Letter</h3>
<table width="100%" style="{{ $kotak }}border-collapse:collapse;">
    <tr><td width="16%" style="{{ $sel }}"><b>Tanggal</b></td><td width="34%" style="{{ $sel }}">: {{ $tanggal }}</td>
        <td width="18%" style="{{ $sel }}border-left:0.3mm solid #111;"><b>{{ $pajak ? 'Jatuh Tempo' : 'No Penawaran' }}</b></td><td style="{{ $sel }}">: {{ $pajak ? $tanggal : $q['nomor'] }}</td></tr>
    <tr><td style="{{ $sel }}"><b>No Invoice</b></td><td style="{{ $sel }}">: {{ $invoice->nomor }}</td>
        <td style="{{ $sel }}border-left:0.3mm solid #111;"><b>{{ $pajak ? '' : 'No PO/SPK' }}</b></td><td style="{{ $sel }}">{{ $pajak ? '' : ': '.$snapshot['so']['nomor'] }}</td></tr>
    <tr><td colspan="2" style="{{ $sel }}border-top:0.3mm solid #111;"><b>Penagihan Kepada :</b><br>{{ $kepada }}<br><br></td>
        <td colspan="2" style="{{ $sel }}border-left:0.3mm solid #111;">@unless($pajak)<b>Jatuh Tempo</b> : {{ $tanggal }}@endunless</td></tr>
</table>
@if($pajak)
<table width="100%" style="margin-top:3mm;"><tr><td width="50%" style="{{ $kotak }}{{ $sel }}"><b>No Penawaran :</b> {{ $q['nomor'] }}</td><td style="{{ $kotak }}{{ $sel }}"><b>No PO/SPK :</b> {{ $snapshot['so']['nomor'] }}</td></tr></table>
@endif
<table width="100%" style="margin-top:2mm;border-collapse:collapse;border-top:0.3mm solid #111;border-bottom:0.3mm solid #111;font-size:8.5pt;">
    <thead><tr>@foreach(['No.', 'No. Cat', 'Item', 'Deskripsi', 'Jumlah', 'Harga Satuan', 'Total Harga'] as $k => $h)<th align="{{ $k > 3 ? 'right' : 'left' }}" style="{{ $sel }}border-bottom:0.3mm solid #111;">{{ $h }}</th>@endforeach</tr></thead>
    <tbody><tr>
        <td style="{{ $sel }}">1</td><td style="{{ $sel }}">{{ $produk['nomor'] ?? '-' }}</td><td width="20%" style="{{ $sel }}">{{ $item }}</td>
        <td width="33%" style="{{ $sel }}">Durasi : {{ $p['durasi_hari'] }} hari<br>Tanggal : {{ $pdf->rentang($p['tgl_mulai'], $p['tgl_selesai']) }}<br>Waktu : {{ $p['waktu'] }}<br>Tempat : {{ $p['lokasi'] }}
            @if($q['tujuan'] !== 'company' || ! $allin)<br>Nama Peserta : {{ collect($snapshot['peserta'])->pluck('nama')->implode(', ') }}@endif
            @if($invoice->termin_ke)<br>Termin : {{ $invoice->termin_ke }}{{ ! empty($t['dari']) ? ' dari '.$t['dari'] : '' }}{{ ! empty($t['keterangan']) ? ' ('.$t['keterangan'].')' : '' }}@endif</td>
        <td align="right" style="{{ $sel }}">{{ $jumlah }}</td><td align="right" style="{{ $sel }}">{{ $angka($harga) }}</td><td align="right" style="{{ $sel }}">{{ $angka($sub) }}</td>
    </tr></tbody>
</table>
<table width="100%" style="margin-top:6mm;border-top:0.3mm solid #111;page-break-inside:avoid;"><tr>
    <td width="62%" style="vertical-align:top;font-size:8pt;padding-right:3mm;"><b>Keterangan</b><ol>
        @if($pajak)
            <li>Pembayaran dilakukan melalui transfer ke {{ $issuer['bank'] }} no rek {{ $issuer['rekening'] }} atas nama {{ $issuer['atas_nama'] }}.</li>
            @if($wapu)<li>Nilai JUMLAH DIBAYAR adalah nilai yang sudah dipotong pajak PPN 11%. Pajak tersebut wajib dibayarkan oleh customer ke negara. Bukti potong dan setor pajak tersebut harap dikirimkan ke LabMania Indonesia melalui email atau WhatsApp.</li>@endif
            @if($invoice->perlakuan_ppn === 'KB')<li>PPN tidak dipungut (Kawasan Berikat).</li>@endif
            <li>Bukti pembayaran{{ $wapu ? ' dan bukti pajak' : '' }} harap dikirimkan melalui nomor WhatsApp {{ $issuer['wa'] ?? '' }} atau email {{ $issuer['email'] ?? '' }} dengan subject email {{ $subjek }}.</li>
        @else
            <li>Pembayaran dilakukan melalui transfer ke {{ $issuer['rekening_non_pajak'] ?? '' }}</li>
            <li>Bukti pembayaran harap dikirimkan melalui nomor WhatsApp {{ $issuer['wa'] ?? '' }} atau email {{ $issuer['email'] ?? '' }} dengan subject {{ $subjek }}</li>
        @endif
    </ol></td>
    <td style="vertical-align:top;"><table width="100%" style="{{ $kotak }}border-collapse:collapse;">
        @php
            $baris = $pajak
                ? ['Sub Total (DPP)' => $angka($sub), 'Diskon' => $diskon ? '-'.$angka($diskon) : '0', 'PPN' => $angka($invoice->ppn), 'Biaya Lain-lain' => $angka($invoice->biaya_lain), 'Total (DPP+PPN)' => $angka($invoice->total_tagihan), 'Jumlah Dibayar' => $angka($invoice->piutang)]
                : ['Sub Total' => 'Rp '.$angka($sub), 'Diskon' => $diskon ? '-'.$angka($diskon) : '0', 'PPN 11% (11%)' => '0', 'Biaya Lain-Lain' => $angka($invoice->biaya_lain), 'Total' => 'Rp '.$angka($invoice->total_tagihan)];
        @endphp
        @foreach($baris as $label => $nilai)
            <tr><td style="{{ $sel }}border-bottom:0.3mm solid #111;">@if($loop->last)<b>{{ $label }}</b>@else{{ $label }}@endif</td><td align="right" style="{{ $sel }}border-bottom:0.3mm solid #111;">@if($loop->last)<b>{{ $nilai }}</b>@else{{ $nilai }}@endif</td></tr>
        @endforeach
    </table></td>
</tr></table>
@if($pajak)
<table width="58%" style="{{ $kotak }}margin-top:2mm;font-size:8pt;"><tr><td style="{{ $sel }}"><b>Data Pembeli :</b><br>{{ $kepada }}<br>{{ $pembeli['alamat'] ?: '-' }}<br>{{ $pembeli['jenis'] }} : {{ $pembeli['nomor'] ?: '-' }}</td></tr></table>
@endif
@include('pdf.ttd-finance', ['nilai' => $invoice->total_tagihan, 'nama' => $issuer['penanda_tangan']])
