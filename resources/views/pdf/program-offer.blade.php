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
@php
    $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    $baris = fn (array $x) => implode('<br>', array_map('e', $x));
    // Judul program sudah memuat varian di belakangnya; varian dipindah ke keterangan abu-abu.
    $varian = $varian ?? null;
    $judul = $varian && str_ends_with($title, ' · '.$varian) ? substr($title, 0, -strlen(' · '.$varian)) : $title;
    $info = implode(' · ', array_filter([$judul !== $title ? $varian : null, $jenisSertifikasi ?? null]));
    $rows = [
        ['Program', e($judul).($info ? ' <span style="color:#6E7390">('.e($info).')</span>' : '')],
        ['Pelaksanaan', e($rentang($p->tgl_mulai, $p->tgl_selesai).' · '.($p->lokasi ?: '—'))],
        ['Durasi', e($p->durasi_hari.' hari')],
        empty($parts)
            ? ['Trainer', e($trainer ?: '—')]
            : ['Terdiri dari', $baris(array_map(fn ($x) => implode(' · ', array_filter([$x['judul'], $rentang($x['tgl_mulai'], $x['tgl_selesai']), $x['jam_pembelajaran'].' JP', 'Trainer '.$x['trainer'], $p->lokasi_sama ? null : implode(', ', array_filter([$x['lokasi'], $x['waktu']]))])), $parts))],
        ['Harga / peserta', $rp($p->harga_jual_peserta)],
        ['Jumlah peserta', empty($parts) ? e($p->target_peserta.' peserta') : $baris(array_map(fn ($x) => $x['judul'].': '.$x['target'].' peserta', $parts))],
        ['Total', $rp(empty($parts) ? $p->harga_jual_peserta * $p->target_peserta : array_sum(array_map(fn ($x) => $x['target'] * $x['harga'], $parts)))],
    ];
@endphp
<table style="width:100%;border-collapse:collapse;border:0.2mm solid #D5DDEA"><tbody>
@foreach ($rows as $i => [$label, $isi])
    <tr><td style="width:28%;padding:2.2mm 3mm;vertical-align:top;text-align:left{{ $i % 2 ? '' : ';background-color:#E3E9F4' }}">{{ $label }}</td><td style="padding:2.2mm 3mm;vertical-align:top;text-align:right;font-weight:bold{{ $i % 2 ? '' : ';background-color:#E3E9F4' }}">{!! $isi !!}</td></tr>
@endforeach
</tbody></table>
<p style="color:#6E7390">Angka diambil dari Penjualan Program Final dan tidak dapat diubah di sini.</p>
