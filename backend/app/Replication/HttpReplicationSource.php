<?php

namespace App\Replication;

use Illuminate\Support\Facades\Http;

/**
 * Lê o status de uma URL da replicação que devolve JSON.
 * Chama: GET REPLICATION_SOURCE_URL?client={ID do cliente}&store={ID da loja}
 */
class HttpReplicationSource implements ReplicationSource
{
    public function name(): string
    {
        return 'API da replicação';
    }

    public function fetch(string $clientExternalId, ?string $storeExternalId): array
    {
        $url = config('monitorly.replication_source_url');
        if (! $url) {
            throw new \RuntimeException('REPLICATION_SOURCE_URL não configurado');
        }
        $req = Http::timeout(10)->acceptJson();
        if ($token = config('monitorly.replication_source_token')) {
            $req = $req->withToken($token);
        }

        return (array) $req->get($url, array_filter(['client' => $clientExternalId, 'store' => $storeExternalId]))->throw()->json();
    }
}
