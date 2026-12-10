<?php

namespace App\Replication;

/** Dados fictícios: sempre o mesmo resultado para a mesma loja, para dar para ver todos os casos na tela. */
class MockReplicationSource implements ReplicationSource
{
    public function name(): string
    {
        return 'dados fictícios';
    }

    public function fetch(string $clientExternalId, ?string $storeExternalId): array
    {
        $seed = crc32($clientExternalId.'|'.$storeExternalId);
        // Maioria funcionando; algumas com atraso; poucas paradas
        $pick = fn (int $n) => match (true) {
            $n % 10 < 7 => ['minutes' => 1 + $n % 4, 'pending' => $n % 3],
            $n % 10 < 9 => ['minutes' => 25 + $n % 20, 'pending' => 12 + $n % 30],
            default => ['minutes' => 60 * 5 + $n % 90, 'pending' => 140 + $n % 60],
        };
        $send = $pick($seed);
        $receive = $pick(intdiv($seed, 7));

        return [
            'send' => ['lastAt' => now()->subMinutes($send['minutes'])->toIso8601String(), 'pending' => $send['pending']],
            'receive' => ['lastAt' => now()->subMinutes($receive['minutes'])->toIso8601String(), 'pending' => $receive['pending']],
        ];
    }
}
