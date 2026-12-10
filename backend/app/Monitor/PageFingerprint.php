<?php

namespace App\Monitor;

/**
 * "Retrato" da página inicial de uma loja, usado no alerta de mudança estranha.
 *
 * Guarda só o que importa e ignora o que muda sozinho a cada visita:
 * - texto visível (sem scripts, estilos, números, datas, horários, tokens e atributos);
 * - título da página;
 * - domínios de fora carregados pela página (scripts, iframes, formulários e
 *   endereços citados dentro de scripts). Domínio novo é o sinal mais comum de invasão
 *   (ex.: script que rouba cartão no checkout).
 */
class PageFingerprint
{
    private const MAX_WORDS = 5000;

    /** Abaixo disso a página tem pouco texto (ex.: loja feita só em JavaScript) e a % não é confiável. */
    private const MIN_WORDS = 20;

    /** Domínios que aparecem em quase todo site e não indicam nada. */
    private const IGNORED_DOMAINS = ['w3.org', 'schema.org', 'xmlns.com', 'ogp.me', 'purl.org'];

    /** Segundos níveis comuns (com.br, co.uk...): o "domínio de verdade" tem 3 partes. */
    private const SECOND_LEVEL = ['com', 'net', 'org', 'gov', 'edu', 'co', 'ac', 'art', 'blog', 'eco', 'emp', 'ind', 'inf', 'ltd', 'srv', 'tur', 'app', 'dev', 'log', 'tec'];

    /**
     * @return array{hash:string,title:string,words:list<string>,word_count:int,html_bytes:int,domains:list<string>}
     */
    public static function fromHtml(string $html, string $pageUrl): array
    {
        $own = self::baseDomain((string) parse_url($pageUrl, PHP_URL_HOST));
        $doc = new \DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $domains = [];
        $add = function (?string $url) use (&$domains, $own) {
            $host = self::hostOf($url);
            if ($host === null) {
                return;
            }
            $d = self::baseDomain($host);
            if ($d !== $own && ! in_array($d, self::IGNORED_DOMAINS, true)) {
                $domains[$d] = true;
            }
        };

        foreach ($doc->getElementsByTagName('script') as $el) {
            if ($el->getAttribute('src') !== '') {
                $add($el->getAttribute('src'));

                continue;
            }
            $type = strtolower($el->getAttribute('type'));
            if (str_contains($type, 'ld+json') || str_contains($type, 'template')) {
                continue; // dados estruturados de produto: não executam nada
            }
            // endereços citados dentro de scripts escritos na própria página
            if (preg_match_all('#https?:\\\\?/\\\\?/([a-z0-9][a-z0-9.-]*\.[a-z]{2,})(?=[/:"\'\\\\?\s]|$)#i', $el->textContent, $m)) {
                foreach ($m[1] as $h) {
                    $add('https://'.$h.'/');
                }
            }
        }
        foreach ($doc->getElementsByTagName('iframe') as $el) {
            $add($el->getAttribute('src'));
        }
        foreach ($doc->getElementsByTagName('form') as $el) {
            $add($el->getAttribute('action'));
        }

        $titleEl = $doc->getElementsByTagName('title')->item(0);
        $title = $titleEl ? self::cleanTitle($titleEl->textContent) : '';

        // texto visível: tira o que não aparece para o visitante
        foreach (['script', 'style', 'noscript', 'template', 'svg', 'head'] as $tag) {
            $nodes = iterator_to_array($doc->getElementsByTagName($tag));
            foreach ($nodes as $n) {
                $n->parentNode?->removeChild($n);
            }
        }
        $body = $doc->getElementsByTagName('body')->item(0);
        $tokens = self::words($body ? $body->textContent : strip_tags($html));

        $unique = array_values(array_unique($tokens));
        sort($unique);
        ksort($domains);

        return [
            'hash' => hash('sha256', implode(' ', $tokens)),
            'title' => $title,
            'words' => array_slice($unique, 0, self::MAX_WORDS),
            'word_count' => count($tokens),
            'html_bytes' => strlen($html),
            'domains' => array_keys($domains),
        ];
    }

    /**
     * Compara o retrato atual com a base aceita.
     *
     * @return array{significant:bool,suspicious:bool,change_percent:int,new_domains:list<string>,reasons:list<array{type:string,text:string}>}
     */
    public static function compare(array $base, array $now, int $thresholdPercent): array
    {
        $reasons = [];
        $newDomains = array_values(array_diff($now['domains'], $base['domains']));
        if ($newDomains) {
            $reasons[] = ['type' => 'new_domains', 'text' => 'Apareceu código carregado de domínio externo novo: '.implode(', ', $newDomains)];
        }

        if ($base['hash'] === $now['hash']) {
            $percent = 0;
        } else {
            $a = $base['words'];
            $b = $now['words'];
            $union = count(array_unique([...$a, ...$b]));
            $percent = $union ? (int) round(100 * (1 - count(array_intersect($a, $b)) / $union)) : 0;
        }

        if ($base['title'] !== '' && $base['title'] !== $now['title']) {
            $reasons[] = ['type' => 'title', 'text' => "Título da página mudou de \"{$base['title']}\" para \"".($now['title'] ?: '(vazio)').'"'];
        }
        if ($base['word_count'] >= 30 && $now['word_count'] < $base['word_count'] * 0.3) {
            $reasons[] = ['type' => 'emptied', 'text' => "A página ficou quase vazia ({$base['word_count']} palavras antes, {$now['word_count']} agora)"];
        } elseif ($percent >= $thresholdPercent && max($base['word_count'], $now['word_count']) >= self::MIN_WORDS) {
            $reasons[] = ['type' => 'content', 'text' => "$percent% do texto da página mudou de uma vez"];
        }

        return [
            'significant' => (bool) $reasons,
            'suspicious' => (bool) $newDomains,
            'change_percent' => $percent,
            'new_domains' => $newDomains,
            'reasons' => $reasons,
        ];
    }

    /** Palavras do texto, sem números, datas, horários ou códigos aleatórios. */
    public static function words(string $text): array
    {
        $text = mb_strtolower(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        // tira pedaços com números (preço, data, hora, estoque, contador, token)
        $text = preg_replace('/\S*\d\S*/u', ' ', $text);
        preg_match_all('/\p{L}{3,30}/u', $text, $m);

        return array_values(array_filter($m[0], fn ($w) => ! self::looksRandom($w)));
    }

    private static function looksRandom(string $w): bool
    {
        // tokens tipo "xkqzjwpvbt": palavras longas quase sem vogais
        return mb_strlen($w) >= 12 && preg_match_all('/[aeiouáéíóúâêôãõy]/u', $w) < mb_strlen($w) / 5;
    }

    private static function cleanTitle(string $t): string
    {
        $t = preg_replace('/\S*\d\S*/u', '', html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return trim(preg_replace('/\s+/u', ' ', $t));
    }

    private static function hostOf(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || ! preg_match('#^(?:https?:)?//#i', $url)) {
            return null; // endereço relativo = mesmo site
        }
        $host = parse_url(str_starts_with($url, '//') ? "https:$url" : $url, PHP_URL_HOST);

        return $host ? strtolower(rtrim($host, '.')) : null;
    }

    /** "cdn2.loja.com.br" vira "loja.com.br" (para não alarmar com subdomínios que giram). */
    public static function baseDomain(string $host): string
    {
        $host = strtolower(rtrim($host, '.'));
        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            return $host;
        }
        $p = explode('.', $host);
        $n = count($p);
        if ($n >= 3 && strlen($p[$n - 1]) === 2 && in_array($p[$n - 2], self::SECOND_LEVEL, true)) {
            return implode('.', array_slice($p, -3));
        }

        return implode('.', array_slice($p, -2));
    }
}
