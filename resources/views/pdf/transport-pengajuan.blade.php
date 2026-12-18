{{-- Cetak Pengajuan Transportasi (RE expense transport_req_print). Angka dari catatan terikat; penyetuju Finance sebenarnya. --}}
<style>
  body { font-family: dejavuserif, serif; font-size: 9pt; color: #111111; }
  .co { text-align: center; font-size: 11pt; font-weight: bold; margin-bottom: 1mm; }
  .band { background: #c2c2c2; text-align: center; font-size: 14pt; font-weight: bold; padding: 1.5mm 0; margin: 3mm 0 1mm 0; }
  .sub { text-align: center; font-size: 9pt; margin-bottom: 4mm; }
  h4 { font-size: 10pt; margin: 4mm 0 1.5mm 0; border-bottom: 0.3mm solid #111111; padding-bottom: 0.8mm; }
  .info td { vertical-align: top; padding: 0.7mm 1mm; font-size: 9pt; }
  .info td.l { width: 33mm; font-weight: bold; }
  .lst { border-collapse: collapse; width: 100%; margin-top: 1.5mm; }
  .lst th, .lst td { border: 0.3mm solid #111111; padding: 1.2mm 1.5mm; font-size: 8pt; }
  .lst th { text-align: center; font-weight: bold; background: #eeeeee; }
  .lst td.n { text-align: right; white-space: nowrap; }
  .lst td.c { text-align: center; }
  .sign td { width: 50%; text-align: center; vertical-align: top; font-size: 9pt; }
  .sign .sp { height: 20mm; }
</style>
<div class="co">{{ $perusahaan }}</div>
<hr>
<div class="band">{{ $judul }}</div>
<div class="sub">{{ $nomor }}</div>

<h4>Informasi</h4>
<table class="info" width="100%"><tr>
  <td width="50%"><table width="100%">
    <tr><td class="l">No. Pengajuan</td><td>: {{ $nomor }}</td></tr>
    <tr><td class="l">Pemohon</td><td>: {{ $pembuat }}</td></tr>
    <tr><td class="l">Tanggal</td><td>: {{ $tanggal }}</td></tr>
  </table></td>
  <td width="50%"><table width="100%">
    <tr><td class="l">Periode</td><td>: {{ $periode }}</td></tr>
    <tr><td class="l">Status</td><td>: {{ $status }}</td></tr>
    <tr><td class="l">Approval Finance</td><td>: {{ $finance ? $finance.' ('.$tgl_finance.')' : '-' }}</td></tr>
  </table></td>
</tr></table>

<h4>Detail Transportasi</h4>
<table class="lst" repeat_header="1">
  <thead>
    <tr><th>No</th><th>Tanggal</th><th>No. Polisi</th><th>Keperluan</th><th>Rute</th><th>COA</th><th>Bensin</th><th>Tol</th><th>Parkir</th><th>Lain-Lain</th><th>KM</th><th>Total</th></tr>
  </thead>
  <tbody>
    @foreach ($rows as $i => $r)
      <tr>
        <td class="c">{{ $i + 1 }}</td>
        <td>{{ $r['tanggal'] }}<br><i>{{ $r['no'] }}</i></td>
        <td>{{ $r['nopol'] }}</td>
        <td>{{ $r['keperluan'] }}</td>
        <td>{{ $r['rute'] }}</td>
        <td>{{ $r['coa'] }}</td>
        <td class="n">{{ $r['bensin'] }}</td>
        <td class="n">{{ $r['tol'] }}</td>
        <td class="n">{{ $r['parkir'] }}</td>
        <td class="n">{{ $r['lainnya'] }}</td>
        <td class="n">{{ $r['km'] }}</td>
        <td class="n">{{ $r['total'] }}</td>
      </tr>
    @endforeach
    <tr>
      <td colspan="6" style="text-align:right;font-weight:bold;">TOTAL</td>
      <td class="n"><b>{{ $sum_bensin }}</b></td><td class="n"><b>{{ $sum_tol }}</b></td><td class="n"><b>{{ $sum_parkir }}</b></td><td class="n"><b>{{ $sum_lainnya }}</b></td>
      <td class="n"><b>{{ $sum_km }}</b></td><td class="n"><b>{{ $total }}</b></td>
    </tr>
  </tbody>
</table>

<h4>Informasi Bank</h4>
<table class="info" width="100%">
  <tr><td class="l">Bank</td><td>: {{ $bank }}</td></tr>
  <tr><td class="l">No. Rekening</td><td>: {{ $no_rekening }}</td></tr>
  <tr><td class="l">Nama Rekening</td><td>: {{ $nama_rekening }}</td></tr>
</table>

<table class="sign" width="100%" style="margin-top:8mm;">
  <tr><td>Mengajukan,</td><td>Finance,</td></tr>
  <tr><td class="sp"></td><td class="sp"></td></tr>
  <tr>
    <td>{{ $pembuat }}<br>{{ $tgl_buat }}</td>
    <td>{{ $finance ?: '........................................' }}<br>{{ $tgl_finance }}</td>
  </tr>
</table>
