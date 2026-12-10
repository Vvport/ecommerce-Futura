<?php

namespace Tests\Feature;

use App\Monitor\DomainChecker;
use App\Monitor\HttpChecker;
use App\Monitor\Ssrf;
use Tests\TestCase;

class SsrfTest extends TestCase
{
    public function test_ips_internos_nao_sao_publicos(): void
    {
        foreach (['127.0.0.1', '10.0.0.5', '192.168.1.10', '172.16.3.4', '169.254.169.254', '0.0.0.0', '::1', 'fc00::1', '::ffff:127.0.0.1', '100.64.0.1'] as $ip) {
            $this->assertFalse(Ssrf::isPublicIp($ip), $ip);
        }
    }

    public function test_ips_publicos_sao_aceitos(): void
    {
        foreach (['8.8.8.8', '200.160.2.3', '2606:4700:4700::1111'] as $ip) {
            $this->assertTrue(Ssrf::isPublicIp($ip), $ip);
        }
    }

    public function test_bloqueia_urls_internas_e_portas_estranhas(): void
    {
        foreach (['http://127.0.0.1/', 'http://localhost/', 'http://169.254.169.254/latest/meta-data', 'http://10.0.0.1/', 'http://[::1]/', 'http://servidor.local/', 'ftp://x.com/', 'http://user:pass@loja.com.br/', 'http://loja.com.br:22/'] as $u) {
            try {
                Ssrf::validateUrl($u);
                $this->fail("deveria bloquear $u");
            } catch (\Throwable) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_aceita_urls_normais(): void
    {
        $this->assertSame('loja.com.br', Ssrf::validateUrl('https://loja.com.br/')['host']);
        $this->assertSame(8080, Ssrf::validateUrl('http://www.loja.com.br:8080/x')['port']);
    }

    public function test_dominio_que_resolve_para_ip_interno_e_bloqueado(): void
    {
        $this->expectExceptionMessageMatches('/interno/');
        Ssrf::resolvePublic('localhost');
    }

    public function test_verificacao_nao_acessa_servico_interno(): void
    {
        $this->assertSame('blocked', (new HttpChecker)->check('http://127.0.0.1/', 1000)->errorType);
    }

    public function test_dominio_registrado(): void
    {
        $this->assertSame('loja.com.br', DomainChecker::registrableDomain('www.loja.com.br'));
        $this->assertSame('example.com', DomainChecker::registrableDomain('shop.example.com'));
    }
}
