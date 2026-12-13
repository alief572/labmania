<style>
    table { width: 100%; border-collapse: collapse; }
    .grid td, .grid th { border: 0.2mm solid #555; padding: 1.2mm 1.5mm; vertical-align: top; }
    .grid th { background: #e8ebf1; }
    .r { text-align: right; } .c { text-align: center; }
    .info td { padding: 0.6mm 0; vertical-align: top; }
</style>

<div style="font-size:14pt;font-weight:bold;">{{ $perusahaan }}</div>
<h2 style="text-align:center;margin:3mm 0;">PURCHASE ORDER</h2>

<table>
    <tr>
        <td style="width:52%;vertical-align:top;">
            <table class="info">
                <tr><td style="width:30%;">To</td><td style="width:3%;">:</td><td><b>{{ $po['supplier'] }}</b></td></tr>
                <tr><td>Contact Person</td><td>:</td><td>{{ $supplier->kontak ?? '-' }}</td></tr>
                <tr><td>Address</td><td>:</td><td>{{ $po['supplier_alamat'] ?: '-' }}</td></tr>
                <tr><td>Phone No</td><td>:</td><td>{{ $supplier->telepon ?? '-' }}</td></tr>
                <tr><td>Email</td><td>:</td><td>{{ $supplier->email ?? '-' }}</td></tr>
            </table>
        </td>
        <td style="width:48%;vertical-align:top;">
            <table class="info">
                <tr><td style="width:35%;">No. PO</td><td style="width:3%;">:</td><td><b>{{ $po['no_surat'] }}</b></td></tr>
                <tr><td>Date</td><td>:</td><td>{{ $tanggal }}</td></tr>
                <tr><td>Departement</td><td>:</td><td>{{ $po['departemen'] ?: '-' }}</td></tr>
                <tr><td>Currency</td><td>:</td><td>{{ $po['mata_uang'] }}{{ $po['mata_uang'] !== 'IDR' ? ' (kurs '.$po['kurs'].')' : '' }}</td></tr>
                <tr><td>PR</td><td>:</td><td>{{ $pr }}</td></tr>
                <tr><td>Delivery Date</td><td>:</td><td>{{ $kirim }}</td></tr>
                <tr><td>PIC</td><td>:</td><td>Purchasing</td></tr>
                <tr><td>Payment Term</td><td>:</td><td>{{ $po['term'] ?: '-' }}</td></tr>
                <tr><td>Ship To</td><td>:</td><td>{{ $perusahaan }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table class="grid" style="margin-top:3mm;">
    <thead><tr><th>Code</th><th>Description</th><th>Unit Measurement</th><th>Qty Pack</th><th>Unit Packing</th><th>Price</th><th>Qty</th><th>Discount</th><th>Total</th></tr></thead>
    <tbody>
        @foreach ($items as $i)
            <tr><td>{{ $i['kode'] }}</td><td>{{ $i['nama'] }}</td><td class="c">{{ $i['unit'] }}</td><td class="r">{{ $i['qty_pack'] }}</td><td>{{ $i['pack'] }}</td><td class="r">{{ $i['harga'] }}</td><td class="r">{{ $i['qty'] }}</td><td class="r">{{ $i['diskon'] }}</td><td class="r">{{ $i['total'] }}</td></tr>
        @endforeach
        <tr><td colspan="8" class="r">Total</td><td class="r">{{ $subtotal }}</td></tr>
        <tr><td colspan="8" class="r">Discount</td><td class="r">{{ $diskon }}</td></tr>
        <tr><td colspan="8" class="r">PPN</td><td class="r">{{ $ppn }}</td></tr>
        <tr><td colspan="8" class="r">Biaya Kirim</td><td class="r">{{ $kirim_biaya }}</td></tr>
        <tr><td colspan="8" class="r"><b>Grand Total</b></td><td class="r"><b>{{ $grand }}</b></td></tr>
    </tbody>
</table>

@if ($top)
    <table class="grid" style="margin-top:3mm;width:70%;">
        <thead><tr><th>TOP</th><th>Progress (%)</th><th>Value</th><th>Keterangan</th></tr></thead>
        <tbody>
            @foreach ($top as $t)
                <tr><td>{{ $t['group'] }}</td><td class="r">{{ $t['persen'] }}</td><td class="r">{{ $t['nilai'] }}</td><td>{{ $t['keterangan'] }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif

<p style="margin-top:3mm;"><b>Syarat &amp; Ketentuan :</b></p>
<ol style="margin:0;">
    @foreach ($terms as $term)
        <li>{{ $term }}</li>
    @endforeach
</ol>

<p><b>Keterangan :</b><br>{!! nl2br(e($po['keterangan'] ?: '-')) !!}</p>

<table class="grid" style="margin-top:4mm;">
    <tr><td class="c" style="width:50%;height:24mm;">Authorized</td><td class="c" style="height:24mm;">Supplier Acceptance</td></tr>
    <tr><td class="c">Purchasing</td><td>Name :<br>Designation :<br>Date :</td></tr>
</table>
