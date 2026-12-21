{{-- Print Pengajuan: tata letak mengikuti input/Contoh print out.pdf dan mockup pagePengajuan (style .pbp-*). Tabel bergaris ganda, label kepala tebal di tengah. --}}
<style>
  body { font-family: dejavuserif, serif; font-size: 9pt; color: #111111; }
  h1 { font-size: 17pt; text-align: center; margin: 1mm 0 5mm 0; }
  .head td { vertical-align: top; padding: 0.8mm 1.5mm; font-size: 8pt; }
  .head td.l { width: 20%; text-align: center; font-weight: bold; }
  .sub { font-size: 11pt; margin: 6mm 0 2mm 0; }
  .lst { border-collapse: separate; border-spacing: 0.5mm; border: 0.3mm solid #111111; width: 100%; }
  .lst th, .lst td { border: 0.3mm solid #111111; padding: 0.6mm 1mm; font-size: 8pt; }
  .lst th { text-align: center; font-weight: bold; }
  .lst td.n { text-align: right; white-space: nowrap; }
  .lst td.c { text-align: center; }
  .pos th { font-size: 7.5pt; }
  .ob { margin: 2mm 0; padding: 1mm 1.5mm; border: 0.3mm solid #000000; font-size: 8pt; }
  .bank td { padding: 0.6mm 0; font-size: 9pt; }
  .bank td.l { width: 32mm; font-weight: bold; }
  .sign td { width: 33%; text-align: center; vertical-align: top; font-size: 9pt; }
  .sign .sp { height: 20mm; }
  .appr td { font-size: 9pt; font-weight: bold; vertical-align: top; padding: 0 2mm; text-align: center; }
  .note { font-size: 7.5pt; color: #333333; margin-top: 4mm; }
</style>
<h1>{{ $judul }}</h1>
<table width="100%"><tr>
  <td width="50%" valign="top"><table class="head" width="100%">
    <tr><td class="l">No. Program</td><td>{{ $program['nomor'] }}</td></tr>
    <tr><td class="l">Customer</td><td>{{ $program['customer'] }}</td></tr>
    <tr><td class="l">Address</td><td>{{ $program['alamat'] }}</td></tr>
    <tr><td class="l">Program</td><td>{{ $program['judul'] }}</td></tr>
    <tr><td class="l">Keterangan</td><td>{{ $keterangan }}</td></tr>
  </table></td>
  <td width="50%" valign="top"><table class="head" width="100%">
    <tr><td class="l">Trainer</td><td>{{ $program['trainer'] }}</td></tr>
    <tr><td class="l">Sales</td><td>{{ $program['sales'] }}</td></tr>
    <tr><td class="l">Waktu</td><td>{{ $program['waktu'] }}</td></tr>
    <tr><td class="l">Lokasi</td><td>{{ $program['lokasi'] }}</td></tr>
    <tr><td class="l">Keperluan</td><td>{{ $keperluan }}</td></tr>
    <tr><td class="l">Tgl Dibutuhkan</td><td>{{ $tgl_dibutuhkan }}</td></tr>
  </table></td>
</tr></table>

<p class="sub">List Item {{ $category }}</p>
<table class="lst" repeat_header="1">
  <thead>
    <tr><th rowspan="2">No.</th><th rowspan="2">Item</th><th colspan="2">Estimasi</th><th rowspan="2">Total Budget</th><th colspan="3">Pengajuan</th><th rowspan="2">Sisa Qty</th><th rowspan="2">Sisa Budget</th></tr>
    <tr><th>Qty</th><th>Price / Unit</th><th>Qty</th><th>Price / Unit</th><th>Total Pengajuan</th></tr>
  </thead>
  <tbody>
    @foreach ($rows as $i => $r)
      <tr>
        <td class="c">{{ $i + 1 }}</td>
        <td>{{ $r['item'] }}@if ($r['luar']) (di luar costing)@endif @if ((float) $r['ob'] > 0)<b>[Overbudget {{ \App\Support\ExpensePdf::angka($r['ob']) }}]</b>@endif</td>
        <td class="n">{{ $r['estimasi_qty'] === null ? '-' : \App\Support\ExpensePdf::qty($r['estimasi_qty']) }}</td>
        <td class="n">{{ $r['estimasi_harga'] === null ? '-' : \App\Support\ExpensePdf::angka($r['estimasi_harga']) }}</td>
        <td class="n">{{ \App\Support\ExpensePdf::angka($r['total_budget']) }}</td>
        <td class="n">{{ \App\Support\ExpensePdf::qty($r['qty']) }}</td>
        <td class="n">{{ \App\Support\ExpensePdf::angka($r['harga']) }}</td>
        <td class="n">{{ \App\Support\ExpensePdf::angka($r['total']) }}</td>
        <td class="n">{{ $r['sisa_qty'] === null ? '-' : \App\Support\ExpensePdf::qty($r['sisa_qty']) }}</td>
        <td class="n">{{ \App\Support\ExpensePdf::angka($r['sisa_budget']) }}</td>
      </tr>
    @endforeach
    <tr><td colspan="2" class="n">Total</td><td></td><td></td><td></td><td class="n">{{ \App\Support\ExpensePdf::qty($total_qty) }}</td><td></td><td class="n">{{ \App\Support\ExpensePdf::angka($total) }}</td><td></td><td></td></tr>
  </tbody>
</table>

<table class="lst pos" style="margin-top:3mm">
  <tr><th>Budget {{ $category }}</th><th>Aktual {{ $category }} (termasuk pengajuan ini)</th><th>Nominal pengajuan ini</th><th>Sisa Budget {{ $category }}</th></tr>
  <tr><td class="n">{{ \App\Support\ExpensePdf::angka($posisi['budget']) }}</td><td class="n">{{ \App\Support\ExpensePdf::angka($posisi['aktual']) }}</td><td class="n">{{ \App\Support\ExpensePdf::angka($posisi['pengajuan']) }}</td><td class="n">{{ \App\Support\ExpensePdf::angka($posisi['sisa']) }}</td></tr>
</table>
@if ((float) $overbudget['nominal'] > 0)
  <p class="ob"><b>OVERBUDGET {{ \App\Support\ExpensePdf::angka($overbudget['nominal']) }}</b> (dalam budget {{ \App\Support\ExpensePdf::angka($overbudget['dalam']) }}). Alasan: {{ $overbudget['alasan'] ?: '-' }}</p>
@endif

<table width="100%" style="margin-top:8mm"><tr>
  <td width="40%" valign="top"><table class="bank">
    <tr><td class="l">Bank</td><td>: {{ $rekening['bank'] }}</td></tr>
    <tr><td class="l">Bank Number</td><td>: {{ $rekening['nomor'] }}</td></tr>
    <tr><td class="l">Account Name</td><td>: {{ $rekening['nama'] }}</td></tr>
  </table></td>
  <td width="60%" valign="top"><table class="sign" width="100%">
    <tr><td><b>Mengajukan</b></td><td><b>Mengetahui</b></td><td><b>Mengetahui</b></td></tr>
    <tr><td class="sp"></td><td class="sp"></td><td class="sp"></td></tr>
    <tr><td><u>&nbsp;&nbsp;{{ $pengaju }}&nbsp;&nbsp;</u><br>{{ $tgl_pengajuan }}</td>
      <td><u>&nbsp;&nbsp;{{ $penyetuju ?: str_repeat("\u{00A0}", 28) }}&nbsp;&nbsp;</u><br>{{ $tgl_approve }}</td>
      <td><u>{{ str_repeat("\u{00A0}", 32) }}</u><br>&nbsp;</td></tr>
  </table></td>
</tr></table>

<table class="appr" style="margin-top:8mm"><tr><td>Tgl Approve {{ $kind }} oleh<br>{{ $role_penyetuju }}</td><td>:</td><td>{{ $tgl_approve }}<br>{{ $jam_approve }}</td></tr></table>

<p class="note">Posisi budget per {{ $posisi_per }}. Lampiran: {{ count($lampiran) ? count($lampiran).' berkas, dicetak di halaman berikutnya' : 'tidak ada' }}.</p>
