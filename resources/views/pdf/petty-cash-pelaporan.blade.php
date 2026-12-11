{{-- Cetak Laporan Pengeluaran Kas Kecil (RE expense_petty_cash pelaporan/print). Angka dari snapshot dokumen; penyetuju sebenarnya. --}}
<style>
  body { font-family: dejavuserif, serif; font-size: 9pt; color: #111111; }
  .co { text-align: center; font-size: 11pt; font-weight: bold; margin-bottom: 1mm; }
  .band { background: #c2c2c2; text-align: center; font-size: 14pt; font-weight: bold; padding: 1.5mm 0; margin: 3mm 0 1mm 0; }
  .sub { text-align: center; font-size: 9pt; margin-bottom: 4mm; }
  h4 { font-size: 10pt; margin: 4mm 0 1.5mm 0; border-bottom: 0.3mm solid #111111; padding-bottom: 0.8mm; }
  .info td { vertical-align: top; padding: 0.7mm 1mm; font-size: 9pt; }
  .info td.l { width: 38mm; font-weight: bold; }
  .lst { border-collapse: collapse; width: 100%; margin-top: 1.5mm; }
  .lst th, .lst td { border: 0.3mm solid #111111; padding: 1.2mm 1.5mm; font-size: 8.5pt; }
  .lst th { text-align: center; font-weight: bold; background: #eeeeee; }
  .lst td.n { text-align: right; white-space: nowrap; }
  .lst td.c { text-align: center; }
  .sign td { width: 50%; text-align: center; vertical-align: top; font-size: 9pt; }
  .sign .sp { height: 22mm; }
  .note { font-size: 8.5pt; margin-top: 1.5mm; }
</style>
<div class="co">{{ $perusahaan }}</div>
<hr>
<div class="band">{{ $judul }}</div>
<div class="sub">{{ $nomor }}</div>

<h4>Informasi</h4>
<table class="info" width="100%"><tr>
  <td width="50%"><table width="100%">
    <tr><td class="l">No. Pelaporan</td><td>: {{ $nomor }}</td></tr>
    <tr><td class="l">Petty Cash</td><td>: {{ $master }}</td></tr>
    <tr><td class="l">Periode</td><td>: {{ $periode }}</td></tr>
    <tr><td class="l">Status</td><td>: {{ $status }}</td></tr>
  </table></td>
  <td width="50%"><table width="100%">
    <tr><td class="l">Saldo Seharusnya</td><td>: {{ $saldo_seharusnya }}</td></tr>
    <tr><td class="l">Saldo Petty Cash</td><td>: {{ $saldo_fisik }}</td></tr>
    <tr><td class="l">Selisih</td><td>: {{ $selisih }}</td></tr>
    <tr><td class="l">Dibuat oleh</td><td>: {{ $pembuat }}</td></tr>
  </table></td>
</tr></table>
@if ($alasan_selisih)<div class="note"><b>Alasan selisih:</b> {{ $alasan_selisih }}</div>@endif
@if ($alasan_reject)<div class="note"><b>Alasan penolakan:</b> {{ $alasan_reject }}</div>@endif

<h4>Daftar Pencatatan</h4>
<table class="lst" repeat_header="1">
  <thead>
    <tr><th>No</th><th>No Pencatatan</th><th>Tanggal</th><th>Request By</th><th>Keterangan</th><th>Nominal</th></tr>
  </thead>
  <tbody>
    @foreach ($items as $i => $c)
      <tr>
        <td class="c">{{ $i + 1 }}</td>
        <td>{{ $c['no'] }}</td>
        <td>{{ $c['tanggal'] }}</td>
        <td>{{ $c['request_by'] }}</td>
        <td>{{ $c['keterangan'] }}</td>
        <td class="n">{{ $c['total'] }}</td>
      </tr>
    @endforeach
    <tr><td colspan="5" style="text-align:right;font-weight:bold;">Grand Total</td><td class="n"><b>{{ $grand_total }}</b></td></tr>
  </tbody>
</table>

@foreach ($items as $c)
  <h4>{{ $c['no'] }} - {{ $c['tanggal'] }}</h4>
  <table class="lst" repeat_header="1">
    <thead>
      <tr><th>COA</th><th>Pengeluaran</th><th>Spesifikasi</th><th>Jumlah</th><th>Nominal</th><th>Total</th></tr>
    </thead>
    <tbody>
      @foreach ($c['lines'] as $l)
        <tr>
          <td>{{ $l['coa'] }}</td>
          <td>{{ $l['pengeluaran'] }}@if ($l['bukti'])<br><i>Bukti: {{ $l['bukti'] }}</i>@endif</td>
          <td>{{ $l['spesifikasi'] }}</td>
          <td class="c">{{ $l['jumlah'] }}</td>
          <td class="n">{{ $l['nominal'] }}</td>
          <td class="n">{{ $l['total'] }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>
@endforeach

<table class="sign" width="100%" style="margin-top:8mm;">
  <tr><td>Dibuat oleh,</td><td>Disetujui oleh,</td></tr>
  <tr><td class="sp"></td><td class="sp"></td></tr>
  <tr>
    <td>{{ $pembuat }}<br>{{ $tgl_buat }}</td>
    <td>{{ $approver ?: '........................................' }}<br>{{ $tgl_approve }}</td>
  </tr>
</table>
