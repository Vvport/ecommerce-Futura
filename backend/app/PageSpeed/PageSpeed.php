<?php

namespace App\PageSpeed;

use Illuminate\Support\Facades\DB;

/** Leitura e gravação das notas de velocidade. */
class PageSpeed
{
    /** Faixas do Google: 90+ bom, 50 a 89 precisa melhorar, abaixo de 50 ruim. */
    public static function level(?int $score): string
    {
        return match (true) {
            $score === null => 'unknown',
            $score >= 90 => 'good',
            $score >= 50 => 'average',
            default => 'poor',
        };
    }

    public static function save(int $storeId, string $strategy, array $r): void
    {
        DB::table('pagespeed_results')->insert([
            'store_id' => $storeId,
            'strategy' => $strategy,
            'score' => $r['score'],
            'metrics' => $r['metrics'] === null ? null : json_encode($r['metrics']),
            'field' => $r['field'] === null ? null : json_encode($r['field']),
            'suggestions' => $r['suggestions'] === null ? null : json_encode($r['suggestions']),
            'error' => $r['error'],
        ]);
    }

    /** Última análise de cada tipo (celular e computador) de uma loja. */
    public static function latest(int $storeId): array
    {
        $rows = DB::select('SELECT DISTINCT ON (strategy) * FROM pagespeed_results WHERE store_id=? ORDER BY strategy, checked_at DESC', [$storeId]);
        $out = ['mobile' => null, 'desktop' => null];
        foreach ($rows as $r) {
            $out[$r->strategy] = self::decode($r);
        }

        return $out;
    }

    /** Última nota válida (sem erro) de celular e computador de várias lojas, para listas e PDF. */
    public static function latestScores(array $storeIds): array
    {
        if (! $storeIds) {
            return [];
        }
        $in = implode(',', array_map('intval', $storeIds));
        $rows = DB::select("SELECT DISTINCT ON (store_id, strategy) store_id, strategy, score, checked_at, suggestions
            FROM pagespeed_results WHERE store_id IN ($in) AND error IS NULL ORDER BY store_id, strategy, checked_at DESC");
        $out = [];
        foreach ($rows as $r) {
            $out[$r->store_id][$r->strategy] = self::decode($r);
        }

        return $out;
    }

    public static function decode(object $r): object
    {
        foreach (['metrics', 'field', 'suggestions'] as $k) {
            if (property_exists($r, $k) && is_string($r->$k)) {
                $r->$k = json_decode($r->$k, true);
            }
        }
        $r->level = self::level($r->score);

        return $r;
    }
}
