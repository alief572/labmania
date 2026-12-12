{{-- Cetak Incoming Barang Stok (RE incoming_stok print_incoming_stok). --}}
<style>
  body { font-family: dejavuserif, serif; font-size: 9pt; color: #111111; }
  .co { text-align: center; font-size: 11pt; font-weight: bold; margin-bottom: 1mm; }
  .band { background: #c2c2c2; text-align: center; font-size: 14pt; font-weight: bold; padding: 1.5mm 0; margin: 3mm 0 4mm 0; }
  .info td { vertical-align: top; padding: 0.7mm 1mm; font-size: 9pt; }
  .info td.l { width: 38mm; font-weight: bold; }
  .lst { border-collapse: collapse; width: 100%; margin-top: 3mm; }
  .lst th, .lst td { border: 0.3mm solid #111111; padding: 1.2mm 1.5mm; font-size: 8.5pt; }
  .lst th { text-align: center; background: #eeeeee; }
  .lst td.n { text-align: right; white-space: nowrap; }
  .lst td.c { text-align: center; }
  .sign td { width: 50%; text-align: center; vertical-align: top; font-size: 9pt; }
  .sign .sp { height: 22mm; }
</style>
<div class="co">{{ $perusahaan }}</div>
<hr>
<div class="band">{{ $judul }}</div>
<table class="info" width="100%"><tr>
  <td width="50%"><table width="100%">
    <tr><td class="l">No Transaksi</td><td>: {{ $kode }}</td></tr>
    <tr><td class="l">Sumber</td><td>: {{ $sumber }}</td></tr>
    <tr><td class="l">Nomor Dokumen / PR</td><td>: {{ $dokumen }}</td></tr>
  </table></td>
  <td width="50%"><table width="100%">
    <tr><td class="l">Gudang Incoming</td><td>: {{ $gudang }}</td></tr>
    <tr><td class="l">Tanggal</td><td>: {{ $tanggal }}</td></tr>
    <tr><td class="l">PIC</td><td>: {{ $pic }}</td></tr>
    <tr><td class="l">Note</td><td>: {{ $note ?: '-' }}</td></tr>
  </table></td>
</tr></table>
<table class="lst" repeat_header="1">
  <thead><tr><th>No</th><th>Stok Name</th><th>Qty</th><th>Unit</th><th>Keterangan</th></tr></thead>
  <tbody>
    @foreach ($items as $i => $r)
      <tr><td class="c">{{ $i + 1 }}</td><td>{{ $r['nama'] }}</td><td class="n">{{ $r['qty'] }}</td><td class="c">{{ $r['unit'] }}</td><td>{{ $r['keterangan'] }}</td></tr>
    @endforeach
  </tbody>
</table>
<table class="sign" width="100%" style="margin-top:8mm;">
  <tr><td>Disiapkan,</td><td>Penerima,</td></tr>
  <tr><td class="sp"></td><td class="sp"></td></tr>
  <tr><td>........................................</td><td>........................................</td></tr>
</table>
