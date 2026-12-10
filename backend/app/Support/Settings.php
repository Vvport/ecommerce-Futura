<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Settings
{
    public const ALERT_TYPES = [
        'offline' => 'Site ficou offline',
        'recovered' => 'Site voltou a funcionar',
        'slow' => 'Lentidão acima do limite',
        'ssl_expiring' => 'Certificado SSL próximo do vencimento',
        'recurring_failures' => 'Falhas recorrentes',
        'critical_incident' => 'Incidente crítico',
        'content_change' => 'Mudança estranha na página (possível invasão)',
        'server_attack' => 'Ataque ou problema no servidor (DDoS, força bruta, varredura)',
        'probe_problem' => 'Local de teste com problema (sonda sem sinal ou servidor sem internet)',
    ];

    public const DEFAULTS = [
        'retries' => 2,                 // tentativas extras antes de confirmar que o site caiu
        'retryDelaySeconds' => 5,
        'alertCooldownMinutes' => 30,   // agrupamento: não repete o mesmo alerta dentro dessa janela
        'sslWarningDays' => 15,
        'domainWarningDays' => 30,
        'recurringThreshold' => 3,      // incidentes em 24h que contam como "falhas recorrentes"
        'contentChangePercent' => 50,   // % do texto da página que precisa mudar de uma vez para alertar
        // Servidor principal (agente)
        'ddosMinRpm' => 600,            // acessos por minuto mínimos para considerar DDoS
        'ddosMultiplier' => 5,          // ... e quantas vezes acima do normal das últimas 24h
        'ipFloodRpm' => 120,            // acessos por minuto de UM IP que já é exagero
        'loginPerIpRpm' => 10,          // tentativas de login por minuto de um IP (força bruta)
        'scanPerIp' => 15,              // pedidos de varredura/ataque de um IP numa rodada
        'serverSilentMinutes' => 5,     // agente sem mandar dados por esse tempo = alerta
        // Teste de outros lugares (sondas)
        'probeConfirmSeconds' => 60,    // quanto espera as sondas responderem antes de decidir com o que tem
        'probeRoutineMinutes' => 5,     // de quanto em quanto tempo cada sonda testa cada loja (fora as confirmações)
        'probeSilentMinutes' => 3,      // sonda sem dar sinal por esse tempo = fora da votação + alerta
        'discordTypes' => ['offline', 'recovered', 'slow', 'ssl_expiring', 'recurring_failures', 'critical_incident', 'content_change', 'server_attack', 'probe_problem'],
    ];

    public const RULES = [
        'retries' => 'required|integer|min:0|max:5',
        'retryDelaySeconds' => 'required|integer|min:1|max:60',
        'alertCooldownMinutes' => 'required|integer|min:1|max:1440',
        'sslWarningDays' => 'required|integer|min:1|max:90',
        'domainWarningDays' => 'required|integer|min:1|max:180',
        'recurringThreshold' => 'required|integer|min:2|max:50',
        'contentChangePercent' => 'required|integer|min:10|max:95',
        'ddosMinRpm' => 'required|integer|min:50|max:1000000',
        'ddosMultiplier' => 'required|integer|min:2|max:100',
        'ipFloodRpm' => 'required|integer|min:10|max:100000',
        'loginPerIpRpm' => 'required|integer|min:2|max:1000',
        'scanPerIp' => 'required|integer|min:2|max:10000',
        'serverSilentMinutes' => 'required|integer|min:2|max:120',
        'probeConfirmSeconds' => 'required|integer|min:20|max:300',
        'probeRoutineMinutes' => 'required|integer|min:1|max:60',
        'probeSilentMinutes' => 'required|integer|min:2|max:60',
        'discordTypes' => 'present|array',
        'discordTypes.*' => 'in:offline,recovered,slow,ssl_expiring,recurring_failures,critical_incident,content_change,server_attack,probe_problem',
    ];

    public static function all(): array
    {
        return Cache::remember('monitorly.settings', 30, function () {
            $row = DB::table('settings')->where('key', 'main')->value('value');

            return array_merge(self::DEFAULTS, $row ? json_decode($row, true) : []);
        });
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    public static function save(array $values): void
    {
        $data = array_intersect_key($values, self::DEFAULTS);
        DB::statement(
            "INSERT INTO settings(key, value) VALUES ('main', ?::jsonb) ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value",
            [json_encode($data)],
        );
        Cache::forget('monitorly.settings');
    }
}
