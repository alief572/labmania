{{-- Laporan Profit Loss Program (PL-FR-14): hal. 1 identitas, plan vs aktual, invoice, refund; hal. 2 biaya per item dan dokumen biaya. --}}
@php
    $pdf = new \App\Support\QuotationPdf;
    $rp = fn ($v) => ($v < 0 ? '- ' : '').'Rp '.number_format(abs((float) $v), 0, ',', '.');
    $sg = fn ($v) => ($v > 0 ? '+' : '').$rp($v);
    $persen = fn ($a) => \App\Support\ProfitLoss::margin($a) === null ? '-' : number_format(\App\Support\ProfitLoss::margin($a) * 100, 1, ',', '.').'%';
    $P = $r['plan']; $A = $r['akt'];
    $dPs = $A['peserta'] - $P['peserta'];
    $kat = ['fixed' => 'Fixed Cost', 'variable' => 'Variable Cost'];
    $th = 'border:0.2mm solid #999;padding:1.2mm;background-color:#eef1f6;';
    $td = 'border:0.2mm solid #999;padding:1.2mm;vertical-align:top;';
    $tabel = 'border-collapse:collapse;font-size:8pt;margin-top:2mm;margin-bottom:3mm;';
@endphp
<h3 style="text-align:center;margin:0 0 3mm;">LAPORAN PROFIT LOSS PROGRAM</h3>
<table width="100%" style="font-size:8.5pt;"><tr>
    <td width="50%" style="vertical-align:top;">No. Program : {{ $r['nomor'] }}<br>Program : {{ $r['judul'] }}<br>Jenis : {{ $r['jenis'] === 'b2b' ? 'B2B' : 'Public' }}{{ $r['is_gratis'] ? ' · Gratis' : '' }}<br>Customer : {{ $r['customer'] }}</td>
    <td style="vertical-align:top;">Tanggal acara : {{ $pdf->rentang($r['tgl_mulai'], $r['tgl_selesai']) }}<br>Lokasi : {{ $r['lokasi'] ?: '-' }}<br>Closed : {{ $pdf->tgl($r['closed_date']) }} {{ substr($r['closed_date'], 11, 5) }}{{ $r['closed_nama'] ? ', '.$r['closed_nama'] : '' }}<br>Harga jual / peserta : {{ $r['is_gratis'] ? 'Gratis'.($r['alasan_gratis'] ? ' ('.$r['alasan_gratis'].')' : '') : $rp($r['harga']) }} (sebelum PPN)</td>
</tr></table>
<table width="100%" style="{{ $tabel }}"><tr><th style="{{ $th }}" align="left">Komponen</th><th style="{{ $th }}" align="right">Plan</th><th style="{{ $th }}" align="right">Aktual</th><th style="{{ $th }}" align="right">Selisih</th></tr>
    <tr><td style="{{ $td }}">Peserta</td><td style="{{ $td }}" align="right">{{ $P['peserta'] }}</td><td style="{{ $td }}" align="right">{{ $A['peserta'] }}</td><td style="{{ $td }}" align="right">{{ ($A['peserta'] > $P['peserta'] ? '+' : '').($A['peserta'] - $P['peserta']) }}</td></tr>
    @foreach(['pendapatan' => 'Pendapatan (sebelum PPN)', 'refund' => 'Refund', 'bersih' => 'Pendapatan Bersih', 'fixed' => 'Biaya Fixed', 'variable' => 'Biaya Variable', 'biaya' => 'Total Biaya', 'profit' => 'Profit (Rugi)'] as $k => $label)
        <tr><td style="{{ $td }}">@if(in_array($k, ['bersih', 'biaya', 'profit']))<b>{{ $label }}</b>@else{{ $label }}@endif</td><td style="{{ $td }}" align="right">{{ $k === 'refund' ? '-' : $rp($P[$k]) }}</td><td style="{{ $td }}" align="right">{{ $rp($A[$k]) }}</td><td style="{{ $td }}" align="right">{{ $k === 'refund' ? '-' : $sg($A[$k] - $P[$k]) }}</td></tr>
    @endforeach
    <tr><td style="{{ $td }}">Margin</td><td style="{{ $td }}" align="right">{{ $persen($P) }}</td><td style="{{ $td }}" align="right">{{ $persen($A) }}</td><td style="{{ $td }}"></td></tr>
</table>
<p style="font-size:7.5pt;color:#444;">Selisih pendapatan {{ $sg($A['pendapatan'] - $P['pendapatan']) }}: jumlah peserta{{ $dPs ? ' ('.($dPs > 0 ? '+' : '-').abs($dPs).' × '.$rp($r['harga']).')' : '' }} {{ $sg($A['d_peserta']) }}; diskon quotation {{ $sg($A['d_diskon']) }}{{ $A['d_gratis'] ? '; peserta gratis '.$A['n_gratis'].' orang '.$sg($A['d_gratis']) : '' }}{{ $A['d_lain'] ? '; harga paket / lainnya '.$sg($A['d_lain']) : '' }}. Pendapatan = nilai Penjualan di invoice (sebelum PPN, tanpa biaya lain-lain). Biaya = Expense Report Selesai dan Direct Payment Paid. Laba kotor program, belum termasuk biaya manajemen.</p>
<b style="font-size:9pt;">Invoice</b>
<table width="100%" style="{{ $tabel }}"><tr>@foreach(['No. Invoice', 'Tanggal', 'Peserta', 'Penjualan', 'PPN', 'Total Tagihan', 'Status'] as $h)<th style="{{ $th }}">{{ $h }}</th>@endforeach</tr>
    @forelse($r['invoices'] as $i)<tr><td style="{{ $td }}">{{ $i['nomor'] }}</td><td style="{{ $td }}">{{ $pdf->tgl($i['tanggal']) }}</td><td style="{{ $td }}" align="right">{{ $i['peserta'] }}</td><td style="{{ $td }}" align="right">{{ $rp($i['penjualan']) }}</td><td style="{{ $td }}" align="right">{{ $rp($i['ppn']) }}</td><td style="{{ $td }}" align="right">{{ $rp($i['total']) }}</td><td style="{{ $td }}">{{ $i['status'] === 'batal' ? 'Batal (tidak dihitung)' : ($i['tanggal_bayar'] ? 'Dibayar '.$pdf->tgl($i['tanggal_bayar']) : 'Belum dibayar') }}</td></tr>
    @empty<tr><td style="{{ $td }}" colspan="7">{{ $r['is_gratis'] ? 'Program gratis: tidak ada invoice.' : 'Tidak ada invoice.' }}</td></tr>@endforelse
</table>
<b style="font-size:9pt;">Refund selesai</b>
<table width="100%" style="{{ $tabel }}"><tr>@foreach(['No. Refund', 'Peserta / Company', 'Invoice', 'Nominal'] as $h)<th style="{{ $th }}">{{ $h }}</th>@endforeach</tr>
    @forelse($r['refunds'] as $x)<tr><td style="{{ $td }}">{{ $x['nomor'] }}</td><td style="{{ $td }}">{{ $x['penerima'] }}</td><td style="{{ $td }}">{{ $x['invoice'] }}</td><td style="{{ $td }}" align="right">{{ $rp($x['nominal']) }}</td></tr>
    @empty<tr><td style="{{ $td }}" colspan="4">Tidak ada Refund.</td></tr>@endforelse
</table>
<pagebreak />
<b style="font-size:9pt;">Biaya per item ({{ $r['nomor'] }})</b>
<table width="100%" style="{{ $tabel }}"><tr>@foreach(['Kategori', 'Item', 'Plan', 'Aktual', 'Selisih'] as $h)<th style="{{ $th }}">{{ $h }}</th>@endforeach</tr>
    @foreach($kat as $k => $label)
        @foreach(array_filter($r['items'], fn ($i) => $i['kategori'] === $k) as $i)<tr><td style="{{ $td }}">{{ $label }}</td><td style="{{ $td }}">{{ $i['item'] }}{{ $i['luar'] ? ' (di luar costing)' : '' }}</td><td style="{{ $td }}" align="right">{{ $rp($i['plan']) }}</td><td style="{{ $td }}" align="right">{{ $rp($i['akt']) }}</td><td style="{{ $td }}" align="right">{{ $sg($i['akt'] - $i['plan']) }}</td></tr>@endforeach
        <tr><td style="{{ $td }}" colspan="2"><b>Total {{ $label }}</b></td><td style="{{ $td }}" align="right"><b>{{ $rp($P[$k]) }}</b></td><td style="{{ $td }}" align="right"><b>{{ $rp($A[$k]) }}</b></td><td style="{{ $td }}" align="right"><b>{{ $sg($A[$k] - $P[$k]) }}</b></td></tr>
    @endforeach
</table>
<b style="font-size:9pt;">Dokumen biaya</b>
<table width="100%" style="{{ $tabel }}"><tr>@foreach(['No. Pengajuan', 'Jenis', 'Kategori', 'Expense Report', 'Diajukan', 'Aktual'] as $h)<th style="{{ $th }}">{{ $h }}</th>@endforeach</tr>
    @forelse($r['dokumen'] as $d)<tr><td style="{{ $td }}">{{ $d['nomor'] }}</td><td style="{{ $td }}">{{ $d['jenis'] === 'kasbon' ? 'Kasbon' : 'Direct Payment' }}</td><td style="{{ $td }}">{{ $kat[$d['kategori']] }}</td><td style="{{ $td }}">{{ $d['jenis'] !== 'kasbon' ? '-' : ($d['nomor_er'] ?: 'Belum ada') }}</td><td style="{{ $td }}" align="right">{{ $rp($d['diajukan']) }}</td><td style="{{ $td }}" align="right">{{ $d['aktual'] === null ? 'Tidak dihitung' : $rp($d['aktual']) }}</td></tr>
    @empty<tr><td style="{{ $td }}" colspan="6">Belum ada pengajuan biaya yang Paid.</td></tr>@endforelse
</table>
<table width="100%" style="margin-top:8mm;page-break-inside:avoid;"><tr>
    <td width="50%" align="center">{{ $pdf->tgl(now()->toDateString()) }}<br>Dibuat oleh,<br><br><br><br><br><b>{{ $pencetak }}</b></td>
    <td align="center"><br>Diketahui oleh,<br><br><br><br><br>Manajemen</td>
</tr></table>
