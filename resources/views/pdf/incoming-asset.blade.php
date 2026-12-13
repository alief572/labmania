<style>
    table { width: 100%; border-collapse: collapse; }
    .grid td, .grid th { border: 0.2mm solid #555; padding: 1.5mm 2mm; vertical-align: top; }
    .grid th { background: #e8ebf1; }
    .r { text-align: right; } .c { text-align: center; }
    .info td { padding: 0.8mm 0; vertical-align: top; }
</style>

<div style="font-size:13pt;font-weight:bold;">{{ $perusahaan }}</div>
<h2 style="text-align:center;margin:4mm 0;">TANDA TERIMA BARANG</h2>

<table class="info">
    <tr><td style="width:18%;">No Transaksi</td><td style="width:2%;">:</td><td>{{ $kode }}</td></tr>
    <tr><td>No PO</td><td>:</td><td>{{ $po }}</td></tr>
    <tr><td>PIC</td><td>:</td><td>{{ $pic }}</td></tr>
    <tr><td>Tanggal Terima</td><td>:</td><td>{{ $tanggal }}</td></tr>
    <tr><td>Note</td><td>:</td><td>{!! nl2br(e($note ?: '-')) !!}</td></tr>
</table>

<table class="grid" style="margin-top:4mm;">
    <thead><tr><th style="width:6%;">#</th><th>Name Barang</th><th style="width:16%;">Qty</th><th style="width:24%;">Keterangan</th><th style="width:18%;">Pemeriksa</th></tr></thead>
    <tbody>
        @foreach ($items as $n => $i)
            <tr><td class="c">{{ $n + 1 }}</td><td>{{ $i['nama'] }}</td><td class="r">{{ $i['qty'] }}</td><td>{{ $i['keterangan'] }}</td><td>{{ $i['pemeriksa'] }}</td></tr>
        @endforeach
    </tbody>
</table>

<table style="margin-top:8mm;">
    <tr><td style="width:75%;"></td><td class="c">Ttd,<br><br><br><br><br>QC Inspector</td></tr>
</table>
