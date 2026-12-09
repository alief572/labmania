<style>
    body { font-family: dejavuserif; font-size: 9pt; color: #111; }
    h1 { text-align: center; font-size: 15pt; margin: 0 0 2mm 0; letter-spacing: 1px; }
    table.meta { width: 100%; margin-bottom: 4mm; }
    table.meta td { padding: 1mm 0; vertical-align: top; }
    table.jurnal { width: 100%; border-collapse: collapse; }
    table.jurnal th { background: #14304F; color: #fff; padding: 2mm; border: 0.2mm solid #14304F; font-size: 8.5pt; text-align: left; }
    table.jurnal td { padding: 2mm; border: 0.2mm solid #999; font-size: 8.5pt; }
    table.jurnal .r { text-align: right; }
    table.jurnal tfoot td { font-weight: bold; background: #F2F6FA; }
    table.sign { width: 100%; margin-top: 12mm; text-align: center; }
    table.sign td { width: 50%; padding-top: 2mm; }
    .line { margin-top: 18mm; border-top: 0.2mm solid #111; display: inline-block; min-width: 55mm; padding-top: 1mm; }
    .note { margin-top: 8mm; font-size: 8pt; color: #444; }
</style>
<h1>BUKTI BANK KELUAR</h1>
<table class="meta">
    <tr><td style="width:22%">Keterangan</td><td style="width:2%">:</td><td>Pengeluaran</td><td style="width:18%">No. BBK</td><td style="width:2%">:</td><td style="width:26%"><b>{{ $payment->bbk_no }}</b></td></tr>
    <tr><td>Dibayar ke</td><td>:</td><td>{{ $payment->nama }} ({{ $payment->bank_tujuan }})</td><td>Tanggal</td><td>:</td><td>{{ $tanggal }}</td></tr>
    <tr><td>Bank pembayar</td><td>:</td><td>{{ trim(($payment->bank_pembayar ?? '').' '.($payment->rek_pembayar ?? '')) ?: '-' }}</td><td>No. Payment</td><td>:</td><td>{{ $payment->no_payment }}</td></tr>
</table>
<table class="jurnal">
    <thead><tr><th style="width:15%">No. Account</th><th style="width:27%">Nama Account</th><th>Keterangan</th><th style="width:15%" class="r">Debit</th><th style="width:15%" class="r">Kredit</th></tr></thead>
    <tbody>
        @foreach ($jurnal as $row)
            <tr><td>{{ $row->coa }}</td><td>{{ $row->nm_coa }}</td><td>{{ $row->keterangan }}</td>
                <td class="r">{{ (float) $row->debit ? number_format((float) $row->debit, 0, ',', '.') : '' }}</td><td class="r">{{ (float) $row->kredit ? number_format((float) $row->kredit, 0, ',', '.') : '' }}</td></tr>
        @endforeach
        @for ($i = 0; $i < $blank; $i++)
            <tr><td>&nbsp;</td><td></td><td></td><td></td><td></td></tr>
        @endfor
    </tbody>
    <tfoot><tr><td colspan="3" style="text-align:right">Total</td><td class="r">{{ number_format($debit, 0, ',', '.') }}</td><td class="r">{{ number_format($kredit, 0, ',', '.') }}</td></tr></tfoot>
</table>
<table class="sign">
    <tr><td>Disetujui</td><td>Kasir</td></tr>
    <tr><td><span class="line">{{ $sign['disetujui'] ?: '(                    )' }}</span></td><td><span class="line">{{ $sign['kasir'] ?: '(                    )' }}</span></td></tr>
</table>
<p class="note">Payment {{ $payment->no_payment }} · Pengajuan {{ $payment->batch }} Transfer {{ $payment->urutan }} · Rekening tujuan {{ $payment->nama }}, {{ $payment->bank_tujuan }} {{ $payment->no_rek }}
    · Dokumen: {{ collect($docs)->pluck('nomor')->implode(', ') }}</p>
