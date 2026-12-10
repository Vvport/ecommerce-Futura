<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportController;
use App\Models\User;
use App\PageSpeed\PageSpeed;
use App\PageSpeed\PageSpeedClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PageSpeedTest extends TestCase
{
    use RefreshDatabase;

    private int $storeId;

    private int $clientId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['monitorly.pagespeed_api_key' => 'chave-teste']);
        $this->clientId = DB::table('clients')->insertGetId(['external_id' => 'T1', 'name' => 'Cliente Teste']);
        $this->storeId = DB::table('stores')->insertGetId(['client_id' => $this->clientId, 'name' => 'Loja Teste', 'url' => 'https://loja.exemplo.com.br', 'active' => true]);
        $this->actingAs(User::create(['name' => 'Suporte', 'email' => 's@teste.com', 'password' => 'senha12345', 'role' => 'support']));
    }

    private function fakeGoogle(): void
    {
        $json = json_decode(file_get_contents(__DIR__.'/../fixtures/pagespeed.json'), true);
        Http::fake([PageSpeedClient::ENDPOINT.'*' => Http::response($json)]);
    }

    public function test_analisa_agora_salva_celular_e_computador(): void
    {
        $this->fakeGoogle();
        // fila "sync" nos testes: roda na hora
        $this->postJson("/api/stores/{$this->storeId}/pagespeed")->assertOk();

        Http::assertSent(fn ($r) => str_contains($r->url(), 'strategy=mobile') && str_contains($r->url(), 'key=chave-teste') && str_contains($r->url(), 'locale=pt_BR'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'strategy=desktop'));
        $this->assertSame(2, DB::table('pagespeed_results')->count());

        $this->getJson("/api/stores/{$this->storeId}/pagespeed")
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('latest.mobile.score', 43)
            ->assertJsonPath('latest.mobile.level', 'poor')
            ->assertJsonPath('latest.desktop.suggestions.0.id', 'render-blocking-insight')
            ->assertJsonCount(2, 'history');

        $this->getJson('/api/stores')->assertOk()->assertJsonPath('0.pagespeed_mobile', 43);

        // não deixa pedir de novo logo em seguida (gasta a cota do Google)
        $this->postJson("/api/stores/{$this->storeId}/pagespeed")->assertStatus(429);
    }

    public function test_erro_do_google_fica_salvo_com_mensagem(): void
    {
        Http::fake([PageSpeedClient::ENDPOINT.'*' => Http::response(['error' => ['code' => 429, 'message' => 'Quota exceeded']], 429)]);
        $this->artisan('monitorly:pagespeed')->assertSuccessful();
        $r = DB::table('pagespeed_results')->where('strategy', 'mobile')->first();
        $this->assertNull($r->score);
        $this->assertStringContainsString('Limite diário', $r->error);
        $this->getJson("/api/stores/{$this->storeId}/pagespeed")->assertJsonPath('history', []);
    }

    public function test_sem_chave_fica_desligado(): void
    {
        config(['monitorly.pagespeed_api_key' => null]);
        Http::fake();
        $this->postJson("/api/stores/{$this->storeId}/pagespeed")->assertStatus(400);
        $this->artisan('monitorly:pagespeed')->assertSuccessful();
        Http::assertNothingSent();
        $this->getJson("/api/stores/{$this->storeId}/pagespeed")->assertJsonPath('configured', false);
    }

    public function test_pdf_do_cliente_mostra_velocidade(): void
    {
        $this->fakeGoogle();
        $this->artisan('monitorly:pagespeed')->assertSuccessful();
        $res = $this->get("/api/reports/client/{$this->clientId}/pdf")->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('content-type'));

        // o HTML usado para gerar o PDF tem a nota e a dica principal
        $html = view('reports.client', [
            'client' => DB::selectOne('SELECT * FROM clients WHERE id=?', [$this->clientId]),
            'r' => ReportController::build(['from' => now()->subDays(30)->toImmutable(), 'to' => now()->toImmutable(), 'clientId' => $this->clientId, 'storeId' => null, 'type' => null]),
            'by' => 'Teste', 'labels' => [], 'statusPt' => [],
            'speed' => PageSpeed::latestScores([$this->storeId]),
        ])->render();
        $this->assertStringContainsString('Velocidade das lojas', $html);
        $this->assertStringContainsString('<span class="score poor">43</span>', $html);
        $this->assertStringContainsString('Bloquear solicitações de renderização', $html);
    }
}
