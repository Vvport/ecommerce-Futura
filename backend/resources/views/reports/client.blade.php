@php
  use App\Support\Fmt;
  $tz = 'America/Sao_Paulo';
  $dt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->tz($tz)->format('d/m/Y H:i') : '-';
  $day = fn ($d) => \Carbon\Carbon::parse($d)->tz($tz)->format('d/m/Y');
  $pct = fn ($v) => $v === null ? '-' : number_format($v, 2, ',', '.').'%';
  $ms = fn ($v) => $v === null ? '-' : $v.' ms';
  $st = ['online' => 'Online', 'unstable' => 'Instável', 'offline' => 'Offline', 'unknown' => '-'];
  $t = $r['totals'];
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Relatório - {{ $client->name }}</title>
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
  .cards { width: 100%; border-spacing: 4px; margin: 10px -4px; }
  .cards td { background: #eff6ff; border-radius: 6px; padding: 8px 10px; width: 20%; }
  .cards .l { color: #475569; font-size: 7.5px; }
  .cards .v { color: #1d4ed8; font-size: 14px; font-weight: bold; margin-top: 3px; }
  table.t { width: 100%; border-collapse: collapse; }
  table.t th { background: #1e293b; color: #fff; text-align: left; padding: 5px; font-size: 8px; }
  table.t td { padding: 5px; border-bottom: 0.5px solid #e2e8f0; vertical-align: top; }
  .url { color: #64748b; font-size: 7.5px; }
  .foot { margin-top: 14px; color: #64748b; font-size: 7px; }
</style>
</head>
<body>
<div class="top"><h1>Monitorly</h1><div>Futura Sistemas · Relatório de monitoramento</div></div>
<div class="wrap">
  <h2>{{ $client->name }}</h2>
  <div class="muted">
    ID do cadastro: {{ $client->external_id }} · Código interno: {{ $client->internal_code ?? '-' }} · Contato: {{ $client->email ?? '-' }} {{ $client->phone }}<br>
    Período: {{ $day($r['from']) }} a {{ $day($r['to']) }} · Gerado em {{ $dt(now()) }} por {{ $by }}
  </div>

  <table class="cards"><tr>
    <td><div class="l">Disponibilidade</div><div class="v">{{ $pct($t['uptime_pct']) }}</div></td>
    <td><div class="l">Tempo médio</div><div class="v">{{ $ms($t['avg_ms']) }}</div></td>
    <td><div class="l">Maior tempo</div><div class="v">{{ $ms($t['max_ms']) }}</div></td>
    <td><div class="l">Incidentes</div><div class="v">{{ $t['incidents'] }}</div></td>
    <td><div class="l">Tempo fora do ar</div><div class="v">{{ Fmt::duration($t['downtime_seconds']) }}</div></td>
  </tr></table>

  <h3>Desempenho por loja</h3>
  <table class="t">
    <tr><th>Loja</th><th>Status atual</th><th>Disponib.</th><th>Tempo médio</th><th>Maior tempo</th><th>Incidentes</th><th>Fora do ar</th></tr>
    @forelse ($r['stores'] as $s)
      <tr>
        <td>{{ $s->store_name }}<br><span class="url">{{ $s->url }}</span></td>
        <td>{{ $st[$s->status] ?? $s->status }}</td>
        <td>{{ $pct($s->uptime_pct) }}</td>
        <td>{{ $ms($s->avg_ms) }}</td>
        <td>{{ $ms($s->max_ms) }}</td>
        <td>{{ $s->incidents }}</td>
        <td>{{ Fmt::duration($s->downtime_seconds) }}</td>
      </tr>
    @empty
      <tr><td colspan="7">Nenhum registro no período</td></tr>
    @endforelse
  </table>

  <h3>Resumo dos incidentes ({{ count($r['incidents']) }})</h3>
  <table class="t">
    <tr><th>#</th><th>Loja</th><th>Início</th><th>Tipo</th><th>HTTP</th><th>Duração</th><th>Status</th></tr>
    @forelse (array_slice($r['incidents'], 0, 300) as $i)
      <tr>
        <td>{{ $i->id }}</td>
        <td>{{ $i->store_name }}</td>
        <td>{{ $dt($i->started_at) }}</td>
        <td>{{ $labels[$i->type] ?? $i->type }}</td>
        <td>{{ $i->http_code ?? '-' }}</td>
        <td>{{ Fmt::duration($i->current_duration) }}{{ $i->recovered_at ? '' : ' (em andamento)' }}</td>
        <td>{{ $statusPt[$i->status] ?? $i->status }}</td>
      </tr>
    @empty
      <tr><td colspan="7">Nenhum incidente no período</td></tr>
    @endforelse
  </table>

  <div class="foot">Disponibilidade = percentual de verificações em que a loja respondeu (online ou instável). Tempo fora do ar = soma dos incidentes críticos no período.</div>
</div>
</body>
</html>
