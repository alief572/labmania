@php $inv = $invoice ?? false; @endphp
<table width="{{ $inv ? '88%' : '100%' }}" align="center" style="border-bottom:{{ $inv ? '0.3mm' : '0.5mm' }} solid #111;{{ $inv ? 'font-family:freesans;' : '' }}"><tr>
    <td width="30%" style="{{ $inv ? 'padding-left:5mm;' : '' }}"><img src="data:image/png;base64,{{ base64_encode(file_get_contents(resource_path('images/logo-labmania.png'))) }}" style="height:{{ $inv ? '17mm' : '15mm' }};"></td>
    <td style="font-size:{{ $inv ? '9pt' : '8pt' }};{{ $inv ? 'padding-bottom:2mm;' : '' }}"><b style="font-size:{{ $inv ? '18pt' : '15pt' }};">PT LabMania Indonesia Jaya</b><br>
        @if($pajak)Jalan Boulevard Selatan, Ruby Commercial No TC 25 Summarecon<br>Bekasi, Marga Mulya, Bekasi Utara<br>Kota Bekasi Jawa Barat<br>Indonesia
        @else Ruko Ruby Commercial No TC25 Summarecon Bekasi<br>Kota Bekasi Jawa Barat<br>Indonesia @endif
    </td>
</tr></table>
