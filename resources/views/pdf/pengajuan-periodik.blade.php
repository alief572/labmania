{{-- Cetak item Pengajuan Periodik, susunan mengikuti Sendigs expense/periodik_print. --}}
<style>
  body { font-family: dejavusans, sans-serif; font-size: 8pt; color: #333333; }
  .head { text-align: center; border-top: 0.6mm solid #333333; border-bottom: 0.3mm solid #333333; padding: 2mm 0; margin-bottom: 3mm; }
  .head b { font-size: 10pt; }
  .title { font-weight: bold; margin: 3mm 0 1mm 0; }
  .info td { vertical-align: top; padding: 0.5mm 1mm; font-size: 8pt; }
  .detail { border-collapse: collapse; }
  .detail th { border: 0.2mm solid #333333; padding: 1.2mm; font-size: 8pt; font-style: italic; text-align: center; }
  .detail td { border: 0.2mm solid #333333; padding: 1.2mm; font-size: 8pt; vertical-align: middle; }
  .r { text-align: right; }
  .c { text-align: center; }
  .sign { border-collapse: collapse; }
  .sign th, .sign td { border-left: 0.2mm solid #333333; border-right: 0.2mm solid #333333; text-align: center; font-size: 8pt; padding: 1.5mm 2mm; }
  .sign th { border-top: 0.2mm solid #333333; border-bottom: 0.2mm solid #333333; }
  .sign .foot td { border-bottom: 0.2mm solid #333333; }
</style>
<div class="head"><b>{{ $judul }}</b><br>{{ $nomor }} (Batch {{ $batch }})</div>

<div class="title">Informasi Pengajuan</div>
<table class="info" width="100%">
  <tr><td width="18%">Department</td><td width="2%">:</td><td width="26%">{{ $departemen }}</td><td width="24%">Approval Management</td><td width="2%">:</td><td>{{ $tanggal_approve }}</td></tr>
  <tr><td>Tanggal Pengajuan</td><td>:</td><td>{{ $tanggal }}</td><td></td><td></td><td></td></tr>
</table>

<div class="title">Detail Pengajuan</div>
<table class="detail" width="100%">
  <thead>
    <tr><th width="4%">No</th><th width="17%">COA</th><th width="12%">Deskripsi</th><th width="13%">Jadwal Pembayaran</th><th width="13%">Budget</th><th width="13%">Perkiraan Biaya</th><th width="13%">Keterangan</th><th width="15%">Bank/No Rek/Nama</th></tr>
  </thead>
  <tbody>
    <tr>
      <td class="c" rowspan="3">1</td><td rowspan="3">{{ $item['coa'] }}</td><td rowspan="3">{{ $item['nama'] }}</td><td class="c" rowspan="3">{{ $item['jadwal'] }}</td>
      <td class="r" rowspan="3">{{ $item['budget'] }}</td><td class="r" rowspan="3">{{ $item['nilai'] }}</td><td rowspan="3">{{ $item['keterangan'] }}</td><td>{{ $item['bank'] }}</td>
    </tr>
    <tr><td>{{ $item['nama_rekening'] }}</td></tr>
    <tr><td>{{ $item['no_rekening'] }}</td></tr>
    <tr><td class="r" colspan="5"><b>Total</b></td><td class="r"><b>{{ $item['nilai'] }}</b></td><td colspan="2"></td></tr>
  </tbody>
</table>

<br><br>
<table class="sign" width="48%" align="right">
  <tr><th width="50%">Finance</th><th width="50%">Management</th></tr>
  <tr><td><br><br><br></td><td><br><br><br></td></tr>
  <tr class="foot">
    @foreach ($signers as $nama)
      <td><b><u>{{ $nama ?: '........................' }}</u></b><br>{{ $tanggal_approve }}</td>
    @endforeach
  </tr>
</table>
