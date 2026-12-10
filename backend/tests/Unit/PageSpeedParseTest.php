<?php

namespace Tests\Unit;

use App\PageSpeed\PageSpeed;
use App\PageSpeed\PageSpeedClient;
use PHPUnit\Framework\TestCase;

class PageSpeedParseTest extends TestCase
{
    private function fixture(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../fixtures/pagespeed.json'), true);
    }

    public function test_le_nota_metricas_e_dados_reais(): void
    {
        $r = PageSpeedClient::parse($this->fixture());
        $this->assertNull($r['error']);
        $this->assertSame(43, $r['score']);
        $this->assertSame(5311.0, $r['metrics']['lcp']['value']);
        $this->assertSame('5,3 s', $r['metrics']['lcp']['display']);
        $this->assertSame(0.041, $r['metrics']['cls']['value']);
        $this->assertSame('AVERAGE', $r['field']['overall']);
        $this->assertSame(0.12, $r['field']['cls']['value']);
        $this->assertSame('FAST', $r['field']['inp']['category']);
    }

    public function test_sugestoes_ordenadas_pelo_que_mais_economiza(): void
    {
        $s = PageSpeedClient::parse($this->fixture())['suggestions'];
        $ids = array_column($s, 'id');
        // a mais importante primeiro; itens ok (nota >= 0,9), informativos e oportunidades antigas repetidas ficam de fora
        $this->assertSame(['render-blocking-insight', 'image-delivery-insight', 'unused-javascript', 'cache-insight'], $ids);
        $this->assertSame(1200, $s[0]['savings_ms']);
        $this->assertSame('As solicitações estão bloqueando a renderização inicial da página.', $s[0]['description']);
        $this->assertSame('https://developer.chrome.com/docs/performance/insights/render-blocking', $s[0]['link']);
        $this->assertSame(825, $s[1]['savings_kb']);
    }

    public function test_erro_do_google_vira_mensagem(): void
    {
        $r = PageSpeedClient::parse(['lighthouseResult' => ['runtimeError' => ['code' => 'NO_FCP', 'message' => 'A página não renderizou nenhum conteúdo.']]]);
        $this->assertNull($r['score']);
        $this->assertStringContainsString('não renderizou', $r['error']);
    }

    public function test_faixas_de_nota(): void
    {
        $this->assertSame('good', PageSpeed::level(90));
        $this->assertSame('average', PageSpeed::level(89));
        $this->assertSame('average', PageSpeed::level(50));
        $this->assertSame('poor', PageSpeed::level(49));
        $this->assertSame('unknown', PageSpeed::level(null));
    }
}
