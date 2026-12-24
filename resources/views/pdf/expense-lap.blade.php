{{-- Cetak Laporan Expense (RE expense expense_print). Angka dari snapshot dokumen; penyetuju Finance dan Management sebenarnya. --}}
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
<div class="sub">{{ $nomor }}@if ($ada_kasbon) - {{ $no_kasbon }}@endif</div>

<h4>Informasi</h4>
<table class="info" width="100%"><tr>
  <td width="50%"><table width="100%">
    <tr><td class="l">No. Dokumen</td><td>: {{ $nomor }}</td></tr>
    <tr><td class="l">Jenis</td><td>: {{ $jenis }}</td></tr>
    @if ($ada_kasbon)<tr><td class="l">No. Kasbon</td><td>: {{ $no_kasbon }}</td></tr>@endif
    <tr><td class="l">Pemohon</td><td>: {{ $pembuat }}</td></tr>
    <tr><td class="l">Tanggal</td><td>: {{ $tanggal }}</td></tr>
  </table></td>
  <td width="50%"><table width="100%">
    <tr><td class="l">Informasi</td><td>: {{ $informasi }}</td></tr>
    <tr><td class="l">Status</td><td>: {{ $status }}</td></tr>
    <tr><td class="l">Approval Finance</td><td>: {{ $finance ? $finance.' ('.$tgl_finance.')' : '-' }}</td></tr>
    <tr><td class="l">Approval Management</td><td>: {{ $management ? $management.' ('.$tgl_management.')' : '-' }}</td></tr>
  </table></td>
</tr></table>

<h4>Detail Realisasi</h4>
<table class="lst" repeat_header="1">
  <thead>
    <tr><th>No</th><th>Tanggal</th><th>Deskripsi</th><th>COA</th><th>Qty</th><th>Harga</th><th>Total</th></tr>
  </thead>
  <tbody>
    @foreach ($rows as $i => $r)
      <tr>
        <td class="c">{{ $i + 1 }}</td>
        <td>{{ $r['tanggal'] }}</td>
        <td>{{ $r['deskripsi'] }}
          @if ($r['spesifikasi'])<br>Spesifikasi: {{ $r['spesifikasi'] }} @endif
          @if ($r['kasbon_awal'])<br>Kasbon awal: {{ $r['kasbon_awal'] }} @endif
          @if ($r['keterangan'])<br><i>{{ $r['keterangan'] }}</i> @endif
        </td>
        <td>{{ $r['coa'] }}</td>
        <td class="n">{{ $r['qty'] }}</td>
        <td class="n">{{ $r['harga'] }}</td>
        <td class="n">{{ $r['total'] }}</td>
      </tr>
    @endforeach
    <tr><td colspan="6" style="text-align:right;font-weight:bold;">Total Expense</td><td class="n"><b>{{ $total_expense }}</b></td></tr>
    @if ($ppn || $pph)
      <tr><td colspan="6" style="text-align:right;">PPN</td><td class="n">{{ $ppn ?: '0.00' }}</td></tr>
      <tr><td colspan="6" style="text-align:right;">PPh {{ $pph_jenis }} (dipotong)</td><td class="n">{{ $pph ?: '0.00' }}</td></tr>
      <tr><td colspan="6" style="text-align:right;font-weight:bold;">Total Dibayar ke Vendor</td><td class="n"><b>{{ $dibayar }}</b></td></tr>
    @endif
    @if ($ada_kasbon)
      <tr><td colspan="6" style="text-align:right;font-weight:bold;">Total Kasbon</td><td class="n"><b>{{ $total_kasbon }}</b></td></tr>
      <tr><td colspan="6" style="text-align:right;font-weight:bold;">Selisih (Kasbon - Expense)</td><td class="n"><b>{{ $selisih }}</b></td></tr>
    @endif
  </tbody>
</table>
@if ($keterangan_selisih)<div class="note"><b>Keterangan selisih:</b> {{ $keterangan_selisih }}</div>@endif

@if ($bank || $no_rekening || $nama_rekening)
<h4>Informasi Bank</h4>
<table class="info" width="100%">
  <tr><td class="l">Bank</td><td>: {{ $bank ?: '-' }}</td></tr>
  <tr><td class="l">No. Rekening</td><td>: {{ $no_rekening ?: '-' }}</td></tr>
  <tr><td class="l">Nama Rekening</td><td>: {{ $nama_rekening ?: '-' }}</td></tr>
</table>
@endif

<table class="sign" width="100%" style="margin-top:8mm;">
  <tr><td>Mengajukan,</td><td>Finance,</td><td>Management,</td></tr>
  <tr><td class="sp"></td><td class="sp"></td><td class="sp"></td></tr>
  <tr>
    <td>{{ $pembuat }}<br>{{ $tgl_buat }}</td>
    <td>{{ $finance ?: '........................................' }}<br>{{ $tgl_finance }}</td>
    <td>{{ $management ?: '........................................' }}<br>{{ $tgl_management }}</td>
  </tr>
</table>
