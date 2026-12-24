{{-- Tanda tangan Finance. Meterai ditempel manual bila nilai > Rp5.000.000 (gambar scan belum tersedia). --}}
<table width="100%" style="margin-top:{{ ($kompak ?? false) ? '4mm' : '8mm' }};page-break-inside:avoid;"><tr>
    @if($kanan ?? false)<td width="64%"></td>@endif
    <td width="36%" align="center">Finance PT LabMania{!! ($satuBaris ?? false) ? ' ' : '<br>' !!}Indonesia Jaya
        <table width="100%"><tr><td align="center" style="height:{{ ($kompak ?? false) ? '18mm' : '22mm' }};vertical-align:middle;border-bottom:0.3mm solid #111;font-size:8pt;color:#777;">{{ $nilai > 5000000 ? 'Meterai' : '' }}</td></tr></table>
        {{ $nama }}</td>
    @unless($kanan ?? false)<td width="64%"></td>@endunless
</tr></table>
