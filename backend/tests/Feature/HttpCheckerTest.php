<?php

namespace Tests\Feature;

use App\Monitor\HttpChecker;
use Tests\LocalServer;
use Tests\TestCase;

/** Verificação HTTP contra um servidor local (IP interno liberado só neste teste). */
class HttpCheckerTest extends TestCase
{
    use LocalServer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['monitorly.allow_private_targets' => true]);
        static::startServer();
    }

    public static function tearDownAfterClass(): void
    {
        static::stopServer();
    }

    public function test_resposta_normal(): void
    {
        $r = (new HttpChecker)->check(static::$base.'/ok', 3000);
        $this->assertSame(200, $r->httpCode);
        $this->assertNull($r->errorType);
        $this->assertGreaterThanOrEqual(0, $r->responseMs);
    }

    public function test_erros_http(): void
    {
        $this->assertSame('http_5xx', (new HttpChecker)->check(static::$base.'/500', 3000)->errorType);
        $this->assertSame('http_4xx', (new HttpChecker)->check(static::$base.'/404', 3000)->errorType);
    }

    public function test_timeout(): void
    {
        $r = (new HttpChecker)->check(static::$base.'/hang', 1000);
        $this->assertFalse($r->ok);
        $this->assertSame('timeout', $r->errorType);
    }

    public function test_redirecionamentos(): void
    {
        $r = (new HttpChecker)->check(static::$base.'/redir-same', 3000);
        $this->assertSame(200, $r->httpCode);
        $this->assertCount(1, $r->redirects);
        $this->assertSame('too_many_redirects', (new HttpChecker)->check(static::$base.'/redir-loop', 3000)->errorType);
    }

    public function test_conexao_recusada_e_protocolo_invalido(): void
    {
        $this->assertSame('connection', (new HttpChecker)->check('http://127.0.0.1:1/', 2000)->errorType);
        $this->assertSame('blocked', (new HttpChecker)->check('file:///etc/passwd', 2000)->errorType);
    }
}
