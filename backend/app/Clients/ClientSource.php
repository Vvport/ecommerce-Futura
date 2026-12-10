<?php

namespace App\Clients;

/**
 * PONTO DE INTEGRAÇÃO COM O SISTEMA INTERNO DA EMPRESA
 *
 * Hoje usamos dados fictícios (MockClientSource, arquivo database/seed/clients.json).
 * Quando os programadores definirem como expor os clientes, basta:
 *   - usar a HttpClientSource (CLIENT_SOURCE=http + CLIENT_SOURCE_URL), se o sistema
 *     interno tiver uma URL que devolva JSON nesse formato; ou
 *   - criar outra classe que implemente esta interface (ex.: lendo direto do banco deles)
 *     e registrar em ClientSync::source().
 * O resto do Monitorly não precisa mudar.
 *
 * Formato de cada cliente:
 * [
 *   'externalId' => 'ID do cadastro', 'internalCode' => 'identificador interno', 'name' => 'Empresa',
 *   'email' => '...', 'phone' => '...', 'status' => 'ativo', 'notes' => '...',
 *   'stores' => [['externalId' => 'ID da loja', 'name' => 'Loja', 'url' => 'https://...', 'intervalMinutes' => 5, 'slowThresholdMs' => 3000]],
 * ]
 */
interface ClientSource
{
    public function name(): string;

    /** @return array<int, array<string, mixed>> */
    public function fetchClients(): array;
}
