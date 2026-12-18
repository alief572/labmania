{{-- Footer format Finance: kode dokumen, halaman, tanggal berlaku. Non Pajak tanpa kode dokumen. --}}
<table width="100%" style="font-family:freesans;font-size:8pt;"><tr>
    <td width="33%">{{ $kode }}</td>
    <td width="34%" align="center"><i>Halaman {PAGENO} dari {nbpg}</i></td>
    <td width="33%" align="right">{{ $kode ? 'Berlaku '.($berlaku ?? '26/07/2025') : '' }}</td>
</tr></table>
