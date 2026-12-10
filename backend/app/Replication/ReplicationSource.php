<?php

namespace App\Replication;

/**
 * PONTO DE INTEGRAÇÃO COM A REPLICAÇÃO (e-commerce <-> ERP)
 *
 * Hoje usamos dados fictícios (MockReplicationSource).
 * Quando os programadores definirem de onde vem o status, basta:
 *   - usar a HttpReplicationSource (REPLICATION_SOURCE=http + REPLICATION_SOURCE_URL), se a replicação
 *     tiver uma URL que devolva JSON nesse formato; ou
 *   - criar outra classe que implemente esta interface e registrar em Replication::source().
 *
 * Formato devolvido (para cada loja):
 * [
 *   'send'    => ['status' => 'ok|atrasado|parado', 'lastAt' => '2026-12-10T10:00:00-03:00', 'pending' => 0],
 *   'receive' => ['status' => 'ok|atrasado|parado', 'lastAt' => '...', 'pending' => 0],
 * ]
 * "send" = envio (e-commerce -> ERP: pedidos, cadastros). "receive" = recebimento (ERP -> e-commerce: estoque, preços...).
 * "status" é opcional: sem ele o Monitorly decide pelo "lastAt" (veja Replication::normalize).
 */
interface ReplicationSource
{
    public function name(): string;

    /**
     * @param  string  $clientExternalId  ID do cadastro do cliente no sistema interno
     * @param  string|null  $storeExternalId  ID da loja no sistema interno (null para lojas cadastradas à mão)
     * @return array{send?: array<string, mixed>, receive?: array<string, mixed>}
     */
    public function fetch(string $clientExternalId, ?string $storeExternalId): array;
}
