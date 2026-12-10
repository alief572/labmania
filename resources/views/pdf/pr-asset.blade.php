{{-- Cetak PR Asset (RE pr_asset print_pr_asset). Angka dari snapshot PR; pembuat dan penyetuju sebenarnya. --}}
<style>
  body { font-family: dejavuserif, serif; font-size: 9pt; color: #111111; }
  .co { text-align: center; font-size: 11pt; font-weight: bold; margin-bottom: 1mm; }
  .band { background: #c2c2c2; text-align: center; font-size: 14pt; font-weight: bold; padding: 1.5mm 0; margin: 3mm 0 4mm 0; }
  .meta td { font-size: 9pt; padding: 0.6mm 0; vertical-align: top; }
  .meta td.l { width: 26mm; font-weight: bold; }
  .lst { border-collapse: collapse; width: 100%; margin-top: 4mm; }
  .lst th, .lst td { border: 0.3mm solid #111111; padding: 1.2mm 1.5mm; font-size: 8.5pt; }
  .lst th { text-align: center; font-weight: bold; background: #eeeeee; }
  .lst td.n { text-align: right; white-space: nowrap; }
  .lst td.c { text-align: center; }
  .sign td { width: 33.33%; text-align: center; vertical-align: top; font-size: 9pt; }
  .sign .sp { height: 24mm; }
  .sign .dots { letter-spacing: 0; }
</style>
<div class="co">{{ $perusahaan }}</div>
<hr>
<div class="band">{{ $judul }}</div>
<table class="meta" width="100%"><tr>
  <td width="55%"><table width="100%">
    <tr><td class="l">No. PR</td><td>: {{ $nomor }}</td></tr>
    <tr><td class="l">Departemen</td><td>: {{ $departemen }}</td></tr>
  </table></td>
  <td width="45%"><table width="100%">
    <tr><td class="l">PR Date</td><td>: {{ $tanggal }}</td></tr>
    <tr><td class="l">Status</td><td>: {{ $status }}</td></tr>
  </table></td>
</tr></table>

<table class="lst">
  <thead>
    <tr><th>No.</th><th>Nama Asset</th><th>COA</th><th>Qty Asset</th><th>Nilai PR (Total)</th><th>Nilai / Unit</th><th>Tgl Dibutuhkan</th></tr>
  </thead>
  <tbody>
    @foreach ($rows as $i => $r)
      <tr>
        <td class="c">{{ $i + 1 }}</td>
        <td>{{ $r['nama'] }}</td>
        <td>{{ $r['coa'] }}</td>
        <td class="c">{{ $r['qty'] }}</td>
        <td class="n">{{ $r['total'] }}</td>
        <td class="n">{{ $r['unit'] }}</td>
        <td class="c">{{ $r['dibutuhkan'] }}</td>
      </tr>
    @endforeach
  </tbody>
</table>

<table class="sign" width="100%" style="margin-top:10mm;">
  <tr><td>Dibuat Oleh,</td><td>Diperiksa Oleh,</td><td>Diketahui Oleh,</td></tr>
  <tr><td class="sp"></td><td class="sp"></td><td class="sp"></td></tr>
  <tr>
    <td>{{ $pembuat ?: '........................................' }}<br>{{ $tgl_buat }}</td>
    <td>........................................</td>
    <td>{{ $penyetuju ?: '........................................' }}<br>{{ $tgl_setuju }}</td>
  </tr>
</table>
