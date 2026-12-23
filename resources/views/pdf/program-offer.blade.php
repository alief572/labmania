<h1>SURAT PENAWARAN</h1>
<p>No. {{ $p->nomor }}</p>
<p>Kepada:<br>
@php
    $tgl = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->locale('id')->translatedFormat('j M Y') : '';
    $rentang = fn ($a, $b) => ! $a ? '—' : (! $b || $a === $b ? $tgl($a) : $tgl($a).' – '.$tgl($b));
@endphp
@if ($company)
    <b>{{ $company->name_customer }}</b><br>
    @if ($company->pic_name)u.p. {{ $company->pic_name }}{{ $company->pic_jabatan ? ', '.$company->pic_jabatan : '' }}<br>@endif
    {{ implode(', ', array_filter([$company->address_office, $company->kota])) }}
@else
    calon peserta
@endif
</p>
<p>Dengan hormat, bersama ini kami menawarkan program berikut:</p>
<table class="tbl"><tbody>
    <tr><th>Program</th><td>{{ $title }}@if (! empty($jenisSertifikasi)) <span style="color:#555">({{ $jenisSertifikasi }})</span>@endif</td></tr>
    <tr><th>Pelaksanaan</th><td>{{ implode(' · ', array_filter([$rentang($p->tgl_mulai, $p->tgl_selesai), $p->waktu, $p->lokasi ?: '—'])) }}</td></tr>
    <tr><th>Durasi</th><td>{{ $p->durasi_hari }} hari</td></tr>
    <tr><th>Jam Pembelajaran</th><td>{{ $p->jam_pembelajaran }} JP</td></tr>
    @if(! empty($parts))
    <tr><th>Terdiri dari</th><td>@foreach($parts as $x){{ $x['judul'] }} · {{ $rentang($x['tgl_mulai'], $x['tgl_selesai']) }} · {{ $x['jam_pembelajaran'] }} JP · Trainer {{ $x['trainer'] }}@if(! $p->lokasi_sama) · {{ implode(', ', array_filter([$x['lokasi'], $x['waktu']])) }}@endif<br>@endforeach</td></tr>
    @else
    <tr><th>Trainer</th><td>{{ $trainer }}</td></tr>
    @endif
    <tr><th>Harga / peserta</th><td>Rp {{ number_format($p->harga_jual_peserta, 0, ',', '.') }}</td></tr>
    <tr><th>Jumlah peserta</th><td>@if(! empty($parts))@foreach($parts as $x){{ $x['judul'] }}: {{ $x['target'] }} peserta<br>@endforeach @else{{ $p->target_peserta }} peserta @endif</td></tr>
    <tr><th>Total</th><td><b>Rp {{ number_format(! empty($parts) ? array_sum(array_map(fn ($x) => $x['target'] * $x['harga'], $parts)) : $p->harga_jual_peserta * $p->target_peserta, 0, ',', '.') }}</b></td></tr>
</tbody></table>
<p>Angka diambil dari Penjualan Program Final dan tidak dapat diubah di sini.</p>
