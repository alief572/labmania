{{-- Cetak PR Stok (BR-PRS-17). Angka dari snapshot PR; penyetuju dan tanggal persetujuan sebenarnya. --}}
<style>
  body { font-family: dejavuserif, serif; font-size: 9pt; color: #111111; }
  h1 { font-size: 16pt; text-align: center; margin: 1mm 0 1mm 0; }
  .co { text-align: center; font-size: 9pt; margin-bottom: 5mm; }
  .head td { vertical-align: top; padding: 0.8mm 1.5mm; font-size: 9pt; }
  .head td.l { width: 32mm; font-weight: bold; }
  .lst { border-collapse: collapse; width: 100%; margin-top: 4mm; }
  .lst th, .lst td { border: 0.3mm solid #111111; padding: 0.8mm 1mm; font-size: 8pt; }
  .lst th { text-align: center; font-weight: bold; }
  .lst td.n { text-align: right; white-space: nowrap; }
  .lst td.c { text-align: center; }
  .sign td { width: 50%; text-align: center; vertical-align: top; font-size: 9pt; }
  .sign .sp { height: 22mm; }
</style>
<h1>{{ $judul }}</h1>
<div class="co">{{ $perusahaan }}</div>
<table width="100%"><tr>
  <td width="50%" valign="top"><table class="head" width="100%">
    <tr><td class="l">No. PR</td><td>{{ $nomor }}</td></tr>
    <tr><td class="l">No. Pengajuan</td><td>{{ $pengajuan }}</td></tr>
    <tr><td class="l">Kategori</td><td>{{ $kategori }}</td></tr>
  </table></td>
  <td width="50%" valign="top"><table class="head" width="100%">
    <tr><td class="l">Tanggal PR</td><td>{{ $tanggal }}</td></tr>
    <tr><td class="l">Tanggal Dibutuhkan</td><td>{{ $dibutuhkan }}</td></tr>
    <tr><td class="l">Tingkat PR</td><td>{{ $tingkat }}</td></tr>
  </table></td>
</tr></table>

<table class="lst" repeat_header="1">
  <thead>
    <tr><th>No.</th><th>Nama Barang</th><th>Spesifikasi</th><th>Tipe</th><th>Qty Stok</th><th>Qty Kebutuhan</th><th>Qty Permintaan</th><th>Satuan</th><th>Qty Pack</th><th>Harga</th><th>Total</th><th>Status</th></tr>
  </thead>
  <tbody>
    @foreach ($rows as $i => $r)
      <tr>
        <td class="c">{{ $i + 1 }}</td>
        <td>{{ $r['nama'] }}</td>
        <td>{{ $r['spec'] }}</td>
        <td>{{ $r['tipe'] }}</td>
        <td class="n">{{ $r['stok'] }}</td>
        <td class="n">{{ $r['kebutuhan'] }}</td>
        <td class="n">{{ $r['qty'] }}</td>
        <td class="c">{{ $r['satuan'] }}</td>
        <td class="n">{{ $r['pack'] }} {{ $r['packing'] }}</td>
        <td class="n">{{ $r['harga'] }}</td>
        <td class="n">{{ $r['total'] }}</td>
        <td class="c">{{ $r['status'] }}</td>
      </tr>
    @endforeach
    <tr><td colspan="10" style="text-align:right;font-weight:bold;">Grand Total</td><td class="n"><b>{{ $total }}</b></td><td></td></tr>
  </tbody>
</table>

<table class="sign" width="100%" style="margin-top:8mm;">
  <tr><td>Mengajukan,</td><td>Menyetujui{{ $tgl_setuju ? ' '.$tgl_setuju : '' }},</td></tr>
  <tr><td class="sp"></td><td class="sp"></td></tr>
  <tr><td>{{ $pembuat }}</td><td>{{ $penyetuju }}</td></tr>
</table>
