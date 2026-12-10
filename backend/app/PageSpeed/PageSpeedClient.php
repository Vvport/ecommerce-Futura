<?php

namespace App\PageSpeed;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Busca a nota de desempenho da página no Google PageSpeed Insights (a mesma do site pagespeed.web.dev).
 * Quem acessa a loja é o Google, não o nosso servidor.
 */
class PageSpeedClient
{
    public const ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    /** Métricas de laboratório mostradas no painel e no PDF. */
    public const METRICS = [
        'largest-contentful-paint' => 'lcp',
        'first-contentful-paint' => 'fcp',
        'total-blocking-time' => 'tbt',
        'cumulative-layout-shift' => 'cls',
        'speed-index' => 'si',
    ];

    /** Dados reais de visitantes (Chrome UX Report). */
    public const FIELD = [
        'LARGEST_CONTENTFUL_PAINT_MS' => 'lcp',
        'INTERACTION_TO_NEXT_PAINT' => 'inp',
        'CUMULATIVE_LAYOUT_SHIFT_SCORE' => 'cls',
    ];

    public static function configured(): bool
    {
        return (bool) config('monitorly.pagespeed_api_key');
    }

    /**
     * Roda a análise e devolve ['score', 'metrics', 'field', 'suggestions', 'error'].
     * Nunca lança exceção: um erro vira o campo "error" (para aparecer no painel).
     */
    public function analyze(string $url, string $strategy): array
    {
        try {
            $res = Http::timeout(150)->connectTimeout(15)->acceptJson()->get(self::ENDPOINT, [
                'url' => $url,
                'strategy' => $strategy,
                'category' => 'performance',
                'locale' => 'pt_BR',
                'key' => config('monitorly.pagespeed_api_key'),
            ]);
        } catch (ConnectionException $e) {
            return self::failure('Não foi possível falar com o Google PageSpeed (tempo esgotado ou sem internet).');
        }

        if (! $res->successful()) {
            $msg = (string) $res->json('error.message', '');

            return self::failure(match (true) {
                $res->status() === 429 => 'Limite diário de análises do Google atingido. Tente amanhã ou aumente a cota da chave.',
                $res->status() === 400 && str_contains($msg, 'API key') => 'Chave do Google PageSpeed inválida (PAGESPEED_API_KEY).',
                $res->status() === 403 => 'Chave do Google PageSpeed sem permissão. Ative a "PageSpeed Insights API" no Google Cloud.',
                $res->status() >= 400 && $res->status() < 500 => 'O Google não conseguiu abrir a loja: '.self::clean($msg),
                default => 'Google PageSpeed fora do ar (erro '.$res->status().'). Tenta de novo mais tarde.',
            });
        }

        return self::parse($res->json() ?? []);
    }

    /** Transforma a resposta do Google no que o Monitorly guarda. Público para os testes. */
    public static function parse(array $json): array
    {
        $lh = $json['lighthouseResult'] ?? null;
        if (! $lh) {
            return self::failure('Resposta do Google sem resultado.');
        }
        if (! empty($lh['runtimeError']['message'])) {
            return self::failure('O Google não conseguiu analisar a loja: '.self::clean($lh['runtimeError']['message']));
        }
        $perf = $lh['categories']['performance'] ?? [];
        $audits = $lh['audits'] ?? [];
        $score = isset($perf['score']) ? (int) round($perf['score'] * 100) : null;
        if ($score === null) {
            return self::failure('O Google não conseguiu calcular a nota desta página.');
        }

        $metrics = [];
        foreach (self::METRICS as $auditId => $key) {
            $a = $audits[$auditId] ?? null;
            if ($a && isset($a['numericValue'])) {
                $metrics[$key] = [
                    'value' => round((float) $a['numericValue'], $key === 'cls' ? 3 : 0),
                    'display' => $a['displayValue'] ?? null,
                    'score' => isset($a['score']) ? round((float) $a['score'], 2) : null,
                ];
            }
        }

        $field = null;
        $le = $json['loadingExperience'] ?? [];
        if (! empty($le['metrics'])) {
            $field = ['overall' => $le['overall_category'] ?? null, 'origin_fallback' => (bool) ($le['origin_fallback'] ?? false)];
            foreach (self::FIELD as $k => $key) {
                if (isset($le['metrics'][$k]['percentile'])) {
                    $p = $le['metrics'][$k]['percentile'];
                    $field[$key] = ['value' => $key === 'cls' ? $p / 100 : $p, 'category' => $le['metrics'][$k]['category'] ?? null];
                }
            }
        }

        return ['score' => $score, 'metrics' => $metrics, 'field' => $field, 'suggestions' => self::suggestions($perf, $audits), 'error' => null];
    }

    /**
     * Pega os itens da categoria "Desempenho" que estão ruins (nota abaixo de 0,9),
     * do que mais economiza tempo para o que menos economiza.
     * Funciona com o formato antigo (oportunidades) e o novo (insights) do Lighthouse.
     */
    private static function suggestions(array $perf, array $audits): array
    {
        $refs = $perf['auditRefs'] ?? [];
        $hasInsights = (bool) array_filter($refs, fn ($r) => ($r['group'] ?? '') === 'insights');
        $out = [];
        foreach ($refs as $ref) {
            $group = $ref['group'] ?? null;
            if (in_array($group, [null, 'metrics', 'hidden', 'budgets'], true) || ($hasInsights && $group === 'load-opportunities')) {
                continue;
            }
            $a = $audits[$ref['id']] ?? null;
            if (! $a || ! isset($a['score']) || $a['score'] >= 0.9
                || ! in_array($a['scoreDisplayMode'] ?? '', ['numeric', 'binary', 'metricSavings'], true)) {
                continue;
            }
            $ms = $a['details']['overallSavingsMs'] ?? null;
            if ($ms === null && ! empty($a['metricSavings'])) {
                $ms = max([0, ...array_values(array_intersect_key($a['metricSavings'], array_flip(['LCP', 'FCP', 'TBT', 'INP'])))]);
            }
            $bytes = $a['details']['overallSavingsBytes'] ?? null;
            [$desc, $link] = self::splitLinks((string) ($a['description'] ?? ''));
            $out[] = [
                'id' => $ref['id'],
                'title' => self::clean((string) ($a['title'] ?? $ref['id'])),
                'description' => $desc,
                'link' => $link,
                'display' => $a['displayValue'] ?? null,
                'savings_ms' => $ms ? (int) round($ms) : null,
                'savings_kb' => $bytes ? (int) round($bytes / 1024) : null,
                'score' => round((float) $a['score'], 2),
            ];
        }
        usort($out, fn ($x, $y) => [$y['savings_ms'] ?? 0, $y['savings_kb'] ?? 0, $x['score']] <=> [$x['savings_ms'] ?? 0, $x['savings_kb'] ?? 0, $y['score']]);

        return array_slice($out, 0, 10);
    }

    /** Tira os links em markdown "[texto](url)" do texto e devolve o primeiro link separado. */
    private static function splitLinks(string $text): array
    {
        $link = null;
        $text = preg_replace_callback('/\[([^\]]+)\]\((https?:[^)\s]+)\)/', function ($m) use (&$link) {
            $link ??= $m[2];

            // "Saiba mais" vira o link separado no painel; outros textos de link ficam
            return preg_match('/^(saiba mais|learn more)/i', trim($m[1])) ? '' : $m[1];
        }, $text);

        return [self::clean($text), $link];
    }

    private static function clean(string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', str_replace('`', '', strip_tags($s))));
    }

    private static function failure(string $msg): array
    {
        return ['score' => null, 'metrics' => null, 'field' => null, 'suggestions' => null, 'error' => mb_substr($msg, 0, 500)];
    }
}
