<?php

namespace Tests\Feature;

use App\Models\User;
use App\Monitor\Runner;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\LocalServer;
use Tests\TestCase;
use Tests\Unit\PageFingerprintTest;

/** Alerta de mudança estranha: base → mudança → alerta sem repetir → aceitar. */
class ContentWatchTest extends TestCase
{
    use LocalServer, RefreshDatabase;

    private int $storeId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['monitorly.allow_private_targets' => true]);
        static::startServer();
        static::setMode('page');
        Settings::save([...Settings::DEFAULTS, 'retryDelaySeconds' => 1]);
        $clientId = DB::table('clients')->insertGetId(['external_id' => 'T1', 'name' => 'Cliente Teste']);
        $this->storeId = DB::table('stores')->insertGetId(['client_id' => $clientId, 'name' => 'Loja Teste', 'url' => static::$base.'/dynamic', 'active' => false]);
    }

    public static function tearDownAfterClass(): void
    {
        static::stopServer();
    }

    private function check(string $html): void
    {
        file_put_contents(sys_get_temp_dir().'/monitorly-test-page', $html);
        $store = DB::selectOne('SELECT s.*, c.name AS client_name FROM stores s JOIN clients c ON c.id=s.client_id WHERE s.id=?', [$this->storeId]);
        (new Runner)->runCheck($store);
    }

    private function alerts(): array
    {
        return DB::table('alerts')->where('type', 'content_change')->orderBy('id')->get()->all();
    }

    public function test_script_externo_novo_alerta_uma_vez_e_aceitar_vira_base(): void
    {
        $this->check(PageFingerprintTest::page());
        $this->assertSame(1, DB::table('page_baselines')->count());

        // token, data e preço mudam: nada acontece
        $this->check(PageFingerprintTest::page());
        $this->assertSame(0, DB::table('content_changes')->count());

        // script de domínio desconhecido aparece: alerta crítico
        $bad = PageFingerprintTest::page(['extra' => '<script src="https://evil-cdn.ru/x.js"></script>']);
        $this->check($bad);
        $this->check($bad);
        $this->check($bad);
        $change = DB::table('content_changes')->first();
        $this->assertTrue($change->suspicious);
        $this->assertSame(3, $change->seen_count);
        $this->assertCount(1, $this->alerts());
        $this->assertSame('critical', $this->alerts()[0]->level);
        $this->assertStringContainsString('evil-cdn.ru', $this->alerts()[0]->message);

        // mais um domínio novo: avisa de novo
        $this->check(PageFingerprintTest::page(['extra' => '<script src="https://evil-cdn.ru/x.js"></script><iframe src="https://outro.xyz/"></iframe>']));
        $this->assertCount(2, $this->alerts());

        // suspeito não fecha sozinho, mesmo se o script sumir
        $this->check(PageFingerprintTest::page());
        $this->assertSame('aberta', DB::table('content_changes')->value('status'));

        $this->actingAs(User::create(['name' => 'Suporte', 'email' => 's@teste.com', 'password' => 'senha12345', 'role' => 'support']));
        $this->getJson('/api/stores')->assertOk()->assertJsonPath('0.content_alert', 'suspicious');
        $this->getJson("/api/stores/{$this->storeId}/content")->assertOk()
            ->assertJsonPath('open.id', $change->id)
            ->assertJsonPath('open.new_domains', ['evil-cdn.ru', 'outro.xyz'])
            ->assertJsonPath('baseline.domains', ['googletagmanager.com', 'lojaexemplo.com.br']);

        $this->postJson("/api/stores/{$this->storeId}/content/{$change->id}/accept")->assertOk();
        $this->postJson("/api/stores/{$this->storeId}/content/{$change->id}/accept")->assertStatus(409);
        $this->assertSame('aceita', DB::table('content_changes')->value('status'));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'aceitou_mudanca_pagina')->count());

        // depois de aceito, o mesmo script não alarma mais
        $this->check($bad);
        $this->assertSame(1, DB::table('content_changes')->count());
        $this->getJson('/api/stores')->assertJsonPath('0.content_alert', null);
    }

    public function test_pagina_trocada_alerta_e_fecha_sozinho_quando_volta(): void
    {
        $this->check(PageFingerprintTest::page());
        $this->check('<html><head><title>Em manutenção</title></head><body>Voltamos logo</body></html>');
        $c = DB::table('content_changes')->first();
        $this->assertFalse($c->suspicious);
        $this->assertSame('warning', $this->alerts()[0]->level);

        $this->check(PageFingerprintTest::page());
        $this->assertSame('normalizada', DB::table('content_changes')->value('status'));
        $this->assertSame(1, DB::table('events')->where('type', 'content_change')->where('level', 'success')->count());
    }

    public function test_desligado_na_loja_nao_compara(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['content_watch' => false]);
        $this->check(PageFingerprintTest::page());
        $this->assertSame(0, DB::table('page_baselines')->count());
    }
}
