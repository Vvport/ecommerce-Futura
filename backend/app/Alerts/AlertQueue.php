<?php

namespace App\Alerts;

use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/** Coloca um alerta na fila. O worker envia por e-mail e Discord. */
class AlertQueue
{
    /**
     * @param  string  $dedupeKey  o mesmo alerta com a mesma chave não é repetido dentro da janela (agrupamento)
     */
    public static function push(string $type, string $title, string $message, string $level, string $dedupeKey, ?int $storeId = null, ?int $incidentId = null, ?int $cooldownMinutes = null, ?int $serverId = null): bool
    {
        $cooldown = $cooldownMinutes ?? Settings::get('alertCooldownMinutes');
        $recent = DB::selectOne(
            "SELECT id FROM alerts WHERE dedupe_key = ? AND created_at > now() - make_interval(mins => ?) LIMIT 1",
            [$dedupeKey, $cooldown],
        );
        if ($recent) {
            return false;
        }
        DB::table('alerts')->insert([
            'type' => $type, 'store_id' => $storeId, 'server_id' => $serverId, 'incident_id' => $incidentId, 'dedupe_key' => $dedupeKey,
            'title' => $title, 'message' => $message, 'level' => $level,
        ]);

        return true;
    }
}
