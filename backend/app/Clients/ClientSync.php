<?php

namespace App\Clients;

use App\Monitor\Ssrf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/** Copia clientes e lojas do sistema interno para o banco do Monitorly. */
class ClientSync
{
    public static function source(): ClientSource
    {
        return config('monitorly.client_source') === 'http' ? new HttpClientSource : new MockClientSource;
    }

    public static function run(): array
    {
        $source = self::source();
        $clients = $source->fetchClients();
        Validator::make(['c' => $clients], [
            'c' => 'array',
            'c.*.externalId' => 'required|string',
            'c.*.name' => 'required|string',
            'c.*.stores' => 'array',
            'c.*.stores.*.externalId' => 'required|string',
            'c.*.stores.*.name' => 'required|string',
            'c.*.stores.*.url' => 'required|string',
            'c.*.stores.*.intervalMinutes' => 'nullable|in:1,3,5,10',
        ])->validate();

        $stores = 0;
        $skipped = [];
        DB::transaction(function () use ($clients, &$stores, &$skipped) {
            foreach ($clients as $c) {
                $clientId = DB::selectOne(<<<'SQL'
                    INSERT INTO clients(external_id, internal_code, name, email, phone, status, notes, synced_at)
                    VALUES (?,?,?,?,?,?,?,now())
                    ON CONFLICT (external_id) DO UPDATE SET internal_code=EXCLUDED.internal_code, name=EXCLUDED.name, email=EXCLUDED.email,
                      phone=EXCLUDED.phone, status=EXCLUDED.status, synced_at=now(), notes = COALESCE(clients.notes, EXCLUDED.notes)
                    RETURNING id
                SQL, [$c['externalId'], $c['internalCode'] ?? null, $c['name'], $c['email'] ?? null, $c['phone'] ?? null, $c['status'] ?? 'ativo', $c['notes'] ?? null])->id;

                foreach ($c['stores'] ?? [] as $s) {
                    try {
                        Ssrf::validateUrl($s['url']);
                    } catch (\Throwable $e) {
                        $skipped[] = "{$s['name']}: {$e->getMessage()}";

                        continue;
                    }
                    // URL e nome vêm do sistema interno; intervalo/limites ajustados no painel são mantidos
                    DB::statement(<<<'SQL'
                        INSERT INTO stores(client_id, external_id, source, name, url, interval_minutes, slow_threshold_ms)
                        VALUES (?,?,'sync',?,?,?,?)
                        ON CONFLICT (external_id) DO UPDATE SET client_id=EXCLUDED.client_id, name=EXCLUDED.name, url=EXCLUDED.url
                    SQL, [$clientId, $s['externalId'], $s['name'], $s['url'], $s['intervalMinutes'] ?? 5, $s['slowThresholdMs'] ?? 3000]);
                    $stores++;
                }
            }
        });
        $result = ['source' => $source->name(), 'clients' => count($clients), 'stores' => $stores, 'skipped' => $skipped];
        Log::info('clientes sincronizados', $result);

        return $result;
    }
}
