<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $r['title'] }}</title>
<style>
  @page { margin: 22mm 14mm 16mm 14mm; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1f2a44; }
  header { position: fixed; top: -16mm; left: 0; right: 0; border-bottom: 2px solid #1f2a44; padding-bottom: 4px; }
  header .co { font-weight: bold; font-size: 10px; }
  header .note { float: right; color: #6b7280; }
  footer { position: fixed; bottom: -10mm; left: 0; right: 0; color: #6b7280; font-size: 8px; border-top: 1px solid #d1d5db; padding-top: 3px; }
  h1 { font-size: 16px; margin: 0 0 4px; }
  .meta { color: #4b5563; margin-bottom: 10px; }
  .meta td { padding: 1px 12px 1px 0; }
  .sum { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
  .sum td { border: 1px solid #d1d5db; padding: 5px 7px; }
  .sum td.k { background: #f3f4f6; width: 35%; }
  h2 { font-size: 11px; margin: 14px 0 5px; padding-bottom: 2px; border-bottom: 1px solid #1f2a44; }
  table.data { width: 100%; border-collapse: collapse; }
  table.data th { background: #1f2a44; color: #fff; text-align: left; padding: 4px 5px; font-weight: bold; }
  table.data td { border-bottom: 1px solid #e5e7eb; padding: 3px 5px; }
  table.data tr:nth-child(even) td { background: #f9fafb; }
  .empty { color: #6b7280; font-style: italic; }
</style>
</head>
<body>
<header><span class="co">{{ $r['company'] }} · Enterprise Operations Intelligence Platform</span><span class="note">{{ config('eoip.company_note') }}</span></header>
<footer>Dibuat {{ $r['generated_at'] }} oleh {{ $r['generated_by'] }} · Sumber: database operasional EOIP</footer>
<h1>{{ $r['title'] }}</h1>
<table class="meta"><tr><td>Periode</td><td><b>{{ $r['period'][0] }} s.d. {{ $r['period'][1] }}</b></td><td>Cakupan</td><td><b>{{ $r['scope'] }}</b></td></tr></table>
<table class="sum">
@foreach (array_chunk($r['summary'], 2, true) as $pair)
<tr>@foreach ($pair as $k => $v)<td class="k">{{ $k }}</td><td><b>{{ $v }}</b></td>@endforeach</tr>
@endforeach
</table>
@foreach ($r['sections'] as $s)
<h2>{{ $s['title'] }}</h2>
@if (count($s['rows']))
<table class="data"><thead><tr>@foreach ($s['columns'] as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
<tbody>@foreach ($s['rows'] as $row)<tr>@foreach ($row as $v)<td>{{ $v }}</td>@endforeach</tr>@endforeach</tbody></table>
@else
<p class="empty">Tidak ada data pada periode dan cakupan ini.</p>
@endif
@endforeach
</body>
</html>
