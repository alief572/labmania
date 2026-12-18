{{-- Cetak PR Departemen (PRD-FR-13). Kolom dan format angka mengikuti BR-50 pada RE modul non_rutin. --}}
<style>
  body { font-family: dejavuserif, serif; font-size: 9pt; color: #111111; }
  h1 { font-size: 16pt; text-align: center; margin: 1mm 0 1mm 0; }
  .co { text-align: center; font-size: 9pt; margin-bottom: 5mm; }
  .head td { vertical-align: top; padding: 0.8mm 1.5mm; font-size: 9pt; }
  .head td.l { width: 28mm; font-weight: bold; }
  .lst { border-collapse: collapse; width: 100%; margin-top: 4mm; }
  .lst th, .lst td { border: 0.3mm solid #111111; padding: 0.8mm 1mm; font-size: 8pt; }
  .lst th { text-align: center; font-weight: bold; }
  .lst td.n { text-align: right; white-space: nowrap; }
  .lst td.c { text-align: center; }
  .bank td { padding: 0.6mm 0; font-size: 9pt; }
  .bank td.l { width: 32mm; font-weight: bold; }
  .sign td { width: 50%; text-align: center; vertical-align: top; font-size: 9pt; }
  .sign .sp { height: 22mm; }
</style>
<h1>{{ $judul }}</h1>
<div class="co">{{ $perusahaan }}</div>
<table width="100%"><tr>
  <td width="50%" valign="top"><table class="head" width="100%">
    <tr><td class="l">No Transaksi</td><td>{{ $nomor }}</td></tr>
    <tr><td class="l">Tingkat PR</td><td>{{ $tingkat }}</td></tr>
    <tr><td class="l">Keterangan</td><td>{{ $keterangan }}</td></tr>
  </table></td>
  <td width="50%" valign="top"><table class="head" width="100%">
    <tr><td class="l">Department</td><td>{{ $departemen }}</td></tr>
    <tr><td class="l">Requestto</td><td>{{ $pembuat }}</td></tr>
    <tr><td class="l">Tanggal</td><td>{{ $tanggal }}</td></tr>
  </table></td>
</tr></table>

<table class="lst" repeat_header="1">
  <thead>
    <tr><th>No.</th><th>Nama Barang/Jasa</th><th>Spesifikasi</th><th>Qty</th><th>Satuan</th><th>COA</th><th>Est Harga</th><th>Est Total</th><th>Tgl Dibutuhkan</th><th>Keterangan</th></tr>
  </thead>
  <tbody>
    @foreach ($rows as $i => $r)
      <tr>
        <td class="c">{{ $i + 1 }}</td>
        <td>{{ $r['nama'] }}</td>
        <td>{{ $r['spec'] }}</td>
        <td class="n">{{ $r['qty'] }}</td>
        <td class="c">{{ $r['satuan'] }}</td>
        <td>{{ $r['coa'] }}</td>
        <td class="n">{{ $r['harga'] }}</td>
        <td class="n">{{ $r['total'] }}</td>
        <td class="c">{{ $r['tanggal'] }}</td>
        <td>{{ $r['keterangan'] }}</td>
      </tr>
    @endforeach
    <tr><td colspan="7" style="text-align:right;font-weight:bold;">Total</td><td class="n"><b>{{ $total }}</b></td><td colspan="2"></td></tr>
  </tbody>
</table>

@if (count($bank))
  <p style="font-weight:bold;margin:4mm 0 1mm 0;">Informasi Bank</p>
  <table class="bank">
    @foreach ($bank as $label => $value)
      <tr><td class="l">{{ $label }}</td><td>{{ $value }}</td></tr>
    @endforeach
  </table>
@endif

<table class="sign" width="100%" style="margin-top:8mm;">
  <tr><td>Dibuat,</td><td>Disetujui,</td></tr>
  <tr><td class="sp"></td><td class="sp"></td></tr>
  <tr><td>{{ $pembuat }}</td><td>{{ $penyetuju }}</td></tr>
</table>
