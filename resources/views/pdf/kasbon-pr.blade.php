{{-- Cetak Kasbon PR (RE expense kasbon_pr_*_print). Angka dari snapshot kasbon; penyetuju Finance dan Management sebenarnya. --}}
<style>
  body { font-family: dejavuserif, serif; font-size: 9pt; color: #111111; }
  .co { text-align: center; font-size: 11pt; font-weight: bold; margin-bottom: 1mm; }
  .band { background: #c2c2c2; text-align: center; font-size: 14pt; font-weight: bold; padding: 1.5mm 0; margin: 3mm 0 1mm 0; }
  .sub { text-align: center; font-size: 9pt; margin-bottom: 4mm; }
  h4 { font-size: 10pt; margin: 4mm 0 1.5mm 0; border-bottom: 0.3mm solid #111111; padding-bottom: 0.8mm; }
  .info td { vertical-align: top; padding: 0.7mm 1mm; font-size: 9pt; }
  .info td.l { width: 33mm; font-weight: bold; }
  .lst { border-collapse: collapse; width: 100%; margin-top: 1.5mm; }
  .lst th, .lst td { border: 0.3mm solid #111111; padding: 1.2mm 1.5mm; font-size: 8.5pt; }
  .lst th { text-align: center; font-weight: bold; background: #eeeeee; }
  .lst td.n { text-align: right; white-space: nowrap; }
  .lst td.c { text-align: center; }
  .sign td { width: 33.33%; text-align: center; vertical-align: top; font-size: 9pt; }
  .sign .sp { height: 22mm; }
  .note { font-size: 8.5pt; margin-top: 1.5mm; }
</style>
<div class="co">{{ $perusahaan }}</div>
<hr>
<div class="band">{{ $judul }}</div>
<div class="sub">{{ $no_pr }} - {{ $nomor }}</div>

<h4>Informasi Pengajuan</h4>
<table class="info" width="100%"><tr>
  <td width="50%"><table width="100%">
    <tr><td class="l">No. Kasbon</td><td>: {{ $nomor }}</td></tr>
    <tr><td class="l">No. PR</td><td>: {{ $no_pr }}</td></tr>
    <tr><td class="l">Jenis PR</td><td>: {{ $jenis }}</td></tr>
    <tr><td class="l">Departemen / Kategori</td><td>: {{ $departemen ?: '-' }}</td></tr>
    <tr><td class="l">Request By</td><td>: {{ $pembuat }}</td></tr>
  </table></td>
  <td width="50%"><table width="100%">
    <tr><td class="l">Tanggal Kasbon</td><td>: {{ $tanggal }}</td></tr>
    <tr><td class="l">Keperluan</td><td>: {{ $keperluan }}</td></tr>
    <tr><td class="l">COA</td><td>: {{ $coa ?: '-' }}</td></tr>
    <tr><td class="l">Approval Finance</td><td>: {{ $finance ? $finance.' ('.$tgl_finance.')' : '-' }}</td></tr>
    <tr><td class="l">Approval Management</td><td>: {{ $management ? $management.' ('.$tgl_management.')' : '-' }}</td></tr>
  </table></td>
</tr></table>
<div class="note"><b>Keterangan:</b> {{ $keterangan }}</div>

<h4>Detail Pengajuan</h4>
<table class="lst" repeat_header="1">
  <thead>
    <tr><th>No</th><th>Nama Barang / Jasa</th>@if ($ada_spec)<th>Spec / Requirement</th>@endif<th>Qty</th><th>Unit</th><th>Harga Satuan</th><th>Total</th></tr>
  </thead>
  <tbody>
    @foreach ($rows as $i => $r)
      <tr>
        <td class="c">{{ $i + 1 }}</td>
        <td>{{ $r['nama'] }}</td>
        @if ($ada_spec)<td>{{ $r['spec'] }}</td>@endif
        <td class="n">{{ $r['qty'] }}</td>
        <td class="c">{{ $r['unit'] }}</td>
        <td class="n">{{ $r['harga'] }}</td>
        <td class="n">{{ $r['total'] }}</td>
      </tr>
    @endforeach
    <tr><td colspan="{{ $ada_spec ? 6 : 5 }}" style="text-align:right;font-weight:bold;">Nominal Kasbon</td><td class="n"><b>{{ $nominal }}</b></td></tr>
  </tbody>
</table>
<div class="note">Nilai PR: {{ $nilai_pr }}@if ($alasan_lebih) &nbsp;|&nbsp; <b>Alasan nominal melebihi nilai PR:</b> {{ $alasan_lebih }}@endif</div>

<h4>Informasi Bank</h4>
<table class="info" width="100%">
  <tr><td class="l">Bank</td><td>: {{ $bank }}</td></tr>
  <tr><td class="l">No. Rekening</td><td>: {{ $no_rekening }}</td></tr>
  <tr><td class="l">Nama Rekening</td><td>: {{ $nama_rekening }}</td></tr>
</table>

<table class="sign" width="100%" style="margin-top:8mm;">
  <tr><td>Mengajukan,</td><td>Finance,</td><td>Management,</td></tr>
  <tr><td class="sp"></td><td class="sp"></td><td class="sp"></td></tr>
  <tr>
    <td>{{ $pembuat }}<br>{{ $tgl_buat }}</td>
    <td>{{ $finance ?: '........................................' }}<br>{{ $tgl_finance }}</td>
    <td>{{ $management ?: '........................................' }}<br>{{ $tgl_management }}</td>
  </tr>
</table>
