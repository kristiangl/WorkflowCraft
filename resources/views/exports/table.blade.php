<!doctype html>
<html lang="en-AU">
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
body { color:#162438; font:10pt DejaVu Sans,sans-serif; }
h1 { color:#{{ $colour }}; font-size:19pt; margin-bottom:8pt; }
p { margin:3pt 0; }
table { margin-top:14pt; border-collapse:collapse; width:100%; }
th,td { padding:6pt; text-align:left; vertical-align:top; border-bottom:1px solid #dee7eb; }
th { background:#{{ $colour }}; color:white; }
@if($wide ?? false) table { font-size:7.5pt; } th,td { padding:4pt 3pt; } @endif
tr { page-break-inside:avoid; }
thead { display:table-header-group; }
</style>
<h1>{{ $title }}</h1>
@foreach($details as $detail)<p>{{ $detail }}</p>@endforeach
<table>
    <thead><tr>@foreach($headings as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach($rows as $row)<tr>@foreach($row as $value)<td>{{ $value }}</td>@endforeach</tr>@endforeach
    </tbody>
</table>
@if($footer !== '')<p style="margin-top:16pt;white-space:pre-wrap">{{ $footer }}</p>@endif
</html>
