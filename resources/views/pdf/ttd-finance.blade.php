{{-- Tanda tangan pembuat Invoice (IVC-FR-22): TTD + cap, ditambah meterai bila nilai > Rp5.000.000. Batas nominal, gambar cap, dan gambar meterai menunggu BA (Q-IVC-21); sementara disediakan tempatnya. --}}
<table width="100%" style="margin-top:{{ ($kompak ?? false) ? '4mm' : '8mm' }};page-break-inside:avoid;"><tr>
    @if($kanan ?? false)<td width="64%"></td>@endif
    <td width="36%" align="center">Finance PT LabMania{!! ($satuBaris ?? false) ? ' ' : '<br>' !!}Indonesia Jaya
        <table width="100%" style="border-collapse:collapse;"><tr>
            <td width="20%" align="center" style="height:{{ ($kompak ?? false) ? '18mm' : '22mm' }};vertical-align:middle;border-bottom:0.3mm solid #111;font-size:7pt;color:#999;">Cap</td>
            <td align="center" style="vertical-align:middle;border-bottom:0.3mm solid #111;">@if($pembuat['ttd'])<img src="{{ $pembuat['ttd'] }}" style="height:15mm;max-width:36mm;">@endif</td>
            <td width="20%" align="center" style="vertical-align:middle;border-bottom:0.3mm solid #111;font-size:7pt;color:#999;">{{ $nilai > 5000000 ? 'Meterai' : '' }}</td></tr></table>
        {{ $pembuat['nama'] }}</td>
    @unless($kanan ?? false)<td width="64%"></td>@endunless
</tr></table>
