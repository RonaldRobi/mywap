<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="utf-8">
<title>Pengesahan Kelulusan Permohonan Keahlian WADAH</title>
<style>
@page { margin: 120pt 0 124pt; }
body { margin: 0; font-family: DejaVu Sans, sans-serif; color: #000; }
.strip { display: block; width: 595pt; }
.header { position: fixed; top: -120pt; left: 0; }
.footer { position: fixed; bottom: -124pt; left: 0; height: 113pt; }
.reference { margin-left: 308pt; height: 24pt; font-size: 8pt; line-height: 10pt; }
.reference .label { display: inline-block; width: 72pt; }
.recipient { box-sizing: border-box; min-height: 56pt; padding: 0 56pt; font-size: 8pt; line-height: 10pt; overflow-wrap: break-word; }
.details { width: 80%; margin: 0 auto; border-collapse: collapse; table-layout: fixed; font-size: 8pt; line-height: 10pt; }
.details td { vertical-align: top; padding: 1.5pt 0; overflow-wrap: break-word; word-wrap: break-word; }
.details .label { width: 35%; }
.details .colon { width: 3%; }
.details .value { font-weight: bold; }
.ending { page-break-inside: avoid; }
.intro { height: 210pt; }
.closing { height: 155pt; }
.benefits { page-break-before: always; }
.preview-mark { position: fixed; top: 40%; left: 0; width: 100%; text-align: center; color: #777; opacity: 0.25; font-size: 48pt; font-weight: bold; transform: rotate(-30deg); z-index: 10; }
</style>
</head>
<body>
@if ($preview ?? false)<div class="preview-mark">CONTOH</div>@endif
<img class="strip header" src="{{ $header }}">
<img class="strip footer" src="{{ $footer }}">
<div class="reference"><span class="label">Rujukan Kami</span> :<br><span class="label">Tarikh</span> : {{ $issued_at }}</div>
<div class="recipient"><strong>{{ mb_strtoupper($name) }}</strong>@foreach ($address_lines as $line)<br>{{ $line }}@endforeach</div>
<img class="strip intro" src="{{ $intro }}">
<table class="details">
<tr><td class="label">Nama Ahli</td><td class="colon">:</td><td class="value">{{ mb_strtoupper($name) }}</td></tr>
<tr><td class="label">Nombor keahlian</td><td class="colon">:</td><td class="value">{{ $member_no === '-' ? '' : $member_no }}</td></tr>
<tr><td class="label">No. Kad Pengenalan</td><td class="colon">:</td><td class="value">{{ $ic_number === '-' ? '' : $ic_number }}</td></tr>
<tr><td class="label">No. Telefon</td><td class="colon">:</td><td class="value">{{ $phone }}</td></tr>
<tr><td class="label">Alamat Perhubungan</td><td class="colon">:</td><td class="value">{{ implode(', ', $address_lines) }}</td></tr>
<tr><td class="label">Negeri</td><td class="colon">:</td><td class="value">{{ $branch === 'Tidak Berkenaan' ? ($state === '-' ? '' : $state) : $branch }}</td></tr>
<tr><td class="label">Tarikh kelulusan</td><td class="colon">:</td><td class="value"></td></tr>
<tr><td class="label">Setiausaha negeri</td><td class="colon">:</td><td class="value">{{ $secretary }}</td></tr>
<tr><td class="label">Nombor perhubungan S/U</td><td class="colon">:</td><td class="value">{{ $secretary_phone }}</td></tr>
</table>
<div class="ending"><img class="strip closing" src="{{ $closing }}"></div>
<div class="benefits"><img class="strip" src="{{ $benefits }}"></div>
</body>
</html>
