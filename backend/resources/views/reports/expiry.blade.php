@php
  $fmt = fn ($d) => \Carbon\Carbon::parse($d)->format('d/m/Y');
  $left = fn ($d) => $d < 0 ? 'VENCEU há '.(-$d).' dia(s)' : ($d === 0 ? 'vence HOJE' : $d.' dia(s)');
  $cls = fn ($d) => $d < 0 ? 'expired' : ($d <= 7 ? 'poor' : ($d <= 15 ? 'average' : 'ok'));
  $sections = [
    ['title' => 'Certificados SSL', 'rows' => $ssl, 'kind' => 'ssl'],
    ['title' => 'Domínios (registro)', 'rows' => $domain, 'kind' => 'domain'],
  ];
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Vencimentos de SSL e domínio</title>
<style>
  @page { margin: 0 0 30px 0; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1e293b; margin: 0; }
  .top { background: #0b1220; color: #fff; padding: 18px 36px; }
  .top h1 { margin: 0; font-size: 18px; }
  .top div { color: #93c5fd; font-size: 8px; margin-top: 3px; }
  .wrap { padding: 18px 36px 0; }
  h2 { font-size: 16px; margin: 0 0 4px; color: #0f172a; }
  h3 { font-size: 12px; margin: 18px 0 6px; color: #0f172a; }
  .muted { color: #475569; font-size: 8px; line-height: 1.5; }
  table.t { width: 100%; border-collapse: collapse; }
  table.t th { background: #1e293b; color: #fff; text-align: left; padding: 5px; font-size: 8px; }
  table.t td { padding: 5px; border-bottom: 0.5px solid #e2e8f0; vertical-align: top; }
  .id { font-weight: bold; font-size: 10px; }
  .url { color: #64748b; font-size: 7.5px; }
  .tag { display: inline-block; border-radius: 8px; padding: 2px 6px; font-weight: bold; font-size: 8px; }
  .ok { background: #dbeafe; color: #1e40af; }
  .average { background: #fef3c7; color: #92400e; }
  .poor { background: #fee2e2; color: #991b1b; }
  .expired { background: #991b1b; color: #fff; }
  .new { color: #1d4ed8; font-size: 7px; font-weight: bold; }
  .foot { margin-top: 14px; color: #64748b; font-size: 7px; }
</style>
</head>
<body>
<div class="top"><h1>Monitorly</h1><div>Futura Sistemas · Aviso interno para suporte e programadores · não enviar ao cliente</div></div>
<div class="wrap">
  <h2>Vencimentos de SSL e domínio</h2>
  <div class="muted">
    Gerado em {{ $generatedAt->format('d/m/Y H:i') }} (horário de Brasília) ·
    Lista tudo que vence em até {{ max($milestones) }} dias ou já venceu ·
    Avisos nos marcos de {{ implode(', ', $milestones) }} dias e no vencimento ·
    "NOVO" = entrou num marco desde o último aviso
  </div>

  @foreach ($sections as $sec)
    @if ($sec['rows'] || $sec['kind'] === 'ssl')
      <h3>{{ $sec['title'] }} ({{ count($sec['rows']) }})</h3>
      <table class="t">
        <tr><th>ID do cliente</th><th>Cliente</th><th>Loja / domínio</th><th>Vence em</th><th>Faltam</th>@if ($sec['kind'] === 'ssl')<th>Emissor</th>@endif</tr>
        @forelse ($sec['rows'] as $r)
          <tr>
            <td class="id">{{ $r->client_external_id }}</td>
            <td>{{ $r->client_name }}</td>
            <td>{{ $r->store_name }}<br><span class="url">{{ $sec['kind'] === 'domain' ? ($r->domain_name ?? $r->host) : $r->host }}</span></td>
            <td>{{ $fmt($r->expires_on) }}</td>
            <td><span class="tag {{ $cls($r->days) }}">{{ $left($r->days) }}</span>@if ($r->is_new)<br><span class="new">NOVO</span>@endif</td>
            @if ($sec['kind'] === 'ssl')<td>{{ $r->ssl_issuer ?? '-' }}</td>@endif
          </tr>
        @empty
          <tr><td colspan="6">Nenhum certificado vencendo</td></tr>
        @endforelse
      </table>
    @endif
  @endforeach

  @php $ids = collect([...$ssl, ...$domain])->pluck('client_external_id')->unique()->sort()->values(); @endphp
  <h3>IDs dos clientes ({{ $ids->count() }})</h3>
  <div>{{ $ids->implode(', ') }}</div>

  <div class="foot">Monitorly · Futura Sistemas</div>
</div>
</body>
</html>
