<?php

namespace App\Clients;

use Illuminate\Support\Facades\Http;

/** Lê os clientes de uma URL do sistema interno que devolve JSON. */
class HttpClientSource implements ClientSource
{
    public function name(): string
    {
        return 'API do sistema interno';
    }

    public function fetchClients(): array
    {
        $url = config('monitorly.client_source_url');
        if (! $url) {
            throw new \RuntimeException('CLIENT_SOURCE_URL não configurado');
        }
        $req = Http::timeout(30)->acceptJson();
        if ($token = config('monitorly.client_source_token')) {
            $req = $req->withToken($token);
        }

        return $req->get($url)->throw()->json();
    }
}
