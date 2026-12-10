<?php

namespace App\Replication;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Status da replicação (envio e recebimento) de uma loja, já limpo para mostrar ao cliente. */
class Replication
{
    public const STATUSES = ['ok', 'atrasado', 'parado', 'desconhecido'];

    public static function source(): ReplicationSource
    {
        return config('monitorly.replication_source') === 'http' ? new HttpReplicationSource : new MockReplicationSource;
    }

    /** @return array{send: array, receive: array} */
    public static function forStore(string $clientExternalId, ?string $storeExternalId): array
    {
        $key = 'replication:'.sha1($clientExternalId.'|'.$storeExternalId);

        return Cache::remember($key, 60, function () use ($clientExternalId, $storeExternalId) {
            try {
                $raw = self::source()->fetch($clientExternalId, $storeExternalId);
            } catch (\Throwable $e) {
                Log::warning('replicação: falha ao buscar status', ['client' => $clientExternalId, 'store' => $storeExternalId, 'error' => $e->getMessage()]);
                $raw = [];
            }

            return ['send' => self::normalize($raw['send'] ?? null), 'receive' => self::normalize($raw['receive'] ?? null)];
        });
    }

    /**
     * Só deixa passar status, data da última sincronização e quantidade na fila
     * (nada de mensagem de erro interna, servidor etc., porque isso vai para o cliente).
     * Sem "status", decide pelo tempo desde a última sincronização.
     */
    public static function normalize(mixed $side): array
    {
        if (! is_array($side)) {
            return ['status' => 'desconhecido', 'lastAt' => null, 'pending' => null];
        }
        $lastAt = null;
        if (! empty($side['lastAt']) && is_string($side['lastAt'])) {
            try {
                $lastAt = CarbonImmutable::parse($side['lastAt']);
            } catch (\Throwable) {
            }
        }
        $pending = isset($side['pending']) && is_numeric($side['pending']) ? max(0, (int) $side['pending']) : null;

        $status = is_string($side['status'] ?? null) ? strtolower($side['status']) : null;
        $status = match ($status) {
            'ok', 'funcionando', 'running' => 'ok',
            'atrasado', 'delayed', 'lento' => 'atrasado',
            'parado', 'stopped', 'erro', 'error' => 'parado',
            default => self::byTime($lastAt),
        };

        return ['status' => $status, 'lastAt' => $lastAt?->toIso8601String(), 'pending' => $pending];
    }

    private static function byTime(?CarbonImmutable $lastAt): string
    {
        if (! $lastAt) {
            return 'desconhecido';
        }
        $minutes = $lastAt->diffInMinutes(now(), true);

        return match (true) {
            $minutes <= config('monitorly.replication_late_minutes') => 'ok',
            $minutes <= config('monitorly.replication_stopped_minutes') => 'atrasado',
            default => 'parado',
        };
    }
}
