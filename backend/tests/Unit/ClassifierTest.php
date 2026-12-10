<?php

namespace Tests\Unit;

use App\Monitor\Classifier;
use App\Monitor\HttpResult;
use PHPUnit\Framework\TestCase;

class ClassifierTest extends TestCase
{
    private function ok(int $ms, array $extra = []): HttpResult
    {
        return new HttpResult(true, $extra['code'] ?? 200, $ms, $extra['final'] ?? 'https://loja.com.br/', $extra['redirects'] ?? [], $extra['type'] ?? null, $extra['msg'] ?? null);
    }

    private function failed(string $type): HttpResult
    {
        return new HttpResult(false, null, null, 'https://loja.com.br/', [], $type, 'falha');
    }

    public function test_rapido_e_online(): void
    {
        $this->assertSame('online', Classifier::classify([$this->ok(300)], 'https://loja.com.br', 3000)['status']);
    }

    public function test_lento_e_instavel(): void
    {
        $c = Classifier::classify([$this->ok(5000)], 'https://loja.com.br', 3000);
        $this->assertSame(['unstable', 'slow'], [$c['status'], $c['errorType']]);
    }

    public function test_falha_em_todas_as_tentativas_e_offline(): void
    {
        $c = Classifier::classify([$this->failed('timeout'), $this->failed('timeout'), $this->failed('timeout')], 'https://loja.com.br', 3000);
        $this->assertSame('offline', $c['status']);
        $this->assertStringContainsString('3 tentativas', $c['reason']);
    }

    public function test_erro_5xx_e_offline(): void
    {
        $this->assertSame('offline', Classifier::classify([$this->ok(100, ['code' => 503, 'type' => 'http_5xx'])], 'https://loja.com.br', 3000)['status']);
    }

    public function test_falhou_e_depois_respondeu_e_intermitente(): void
    {
        $c = Classifier::classify([$this->failed('connection'), $this->ok(200)], 'https://loja.com.br', 3000);
        $this->assertSame(['unstable', 'intermittent'], [$c['status'], $c['errorType']]);
    }

    public function test_erro_4xx_e_instavel(): void
    {
        $this->assertSame('unstable', Classifier::classify([$this->ok(100, ['code' => 404, 'type' => 'http_4xx'])], 'https://loja.com.br', 3000)['status']);
    }

    public function test_redirecionar_para_outro_dominio_e_instavel(): void
    {
        $c = Classifier::classify([$this->ok(100, ['redirects' => ['https://golpe.com/'], 'final' => 'https://golpe.com/'])], 'https://loja.com.br', 3000);
        $this->assertSame('unexpected_redirect', $c['errorType']);
    }

    public function test_redirecionar_para_www_e_online(): void
    {
        $c = Classifier::classify([$this->ok(100, ['redirects' => ['https://www.loja.com.br/'], 'final' => 'https://www.loja.com.br/'])], 'https://loja.com.br', 3000);
        $this->assertSame('online', $c['status']);
    }
}
