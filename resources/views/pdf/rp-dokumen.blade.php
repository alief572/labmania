{{-- Cetak dokumen sumber Request Payment (Periodik, Invoice PO): bagian label-nilai dan kolom tanda tangan. --}}
<style>
  body { font-family: dejavuserif, serif; font-size: 9pt; color: #111111; }
  .co { text-align: center; font-size: 11pt; font-weight: bold; margin-bottom: 1mm; }
  .band { background: #c2c2c2; text-align: center; font-size: 14pt; font-weight: bold; padding: 1.5mm 0; margin: 3mm 0 1mm 0; }
  .sub { text-align: center; font-size: 9pt; margin-bottom: 4mm; }
  h4 { font-size: 10pt; margin: 4mm 0 1.5mm 0; border-bottom: 0.3mm solid #111111; padding-bottom: 0.8mm; }
  .info td { vertical-align: top; padding: 0.7mm 1mm; font-size: 9pt; }
  .info td.l { width: 40mm; font-weight: bold; }
  .sign td { width: 50%; text-align: center; vertical-align: top; font-size: 9pt; }
  .sign .sp { height: 22mm; }
</style>
<div class="co">{{ $perusahaan }}</div>
<hr>
<div class="band">{{ $judul }}</div>
<div class="sub">{{ $nomor }}</div>

@foreach ($sections as $title => $pairs)
  <h4>{{ $title }}</h4>
  <table class="info" width="100%">
    @foreach ($pairs as [$label, $value])
      <tr><td class="l">{{ $label }}</td><td>: {{ $value }}</td></tr>
    @endforeach
  </table>
@endforeach

@if (count($signers))
  <br>
  <table class="sign" width="100%"><tr>
    <td>Dibuat oleh,<div class="sp"></div>( {{ $signers[0] ?: '........................' }} )</td>
    <td>Disetujui oleh,<div class="sp"></div>( {{ $signers[1] ?: '........................' }} )</td>
  </tr></table>
@endif
