<?php

namespace Tests\Feature;

use App\Models\User;
use App\Replication\Replication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClientPanelTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'chave-de-teste-do-ecommerce';

    private int $clientId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['monitorly.ecommerce_api_token' => self::KEY]);
        $this->clientId = DB::table('clients')->insertGetId(['external_id' => 'CLI-1', 'name' => 'Loja Teste', 'email' => 'segredo@cliente.com']);
        DB::table('stores')->insert([
            'client_id' => $this->clientId, 'external_id' => 'LOJ-1', 'name' => 'Loja principal', 'url' => 'https://www.loja.com.br',
            'last_http_code' => 200, 'ssl_valid_to' => now()->addDays(10), 'ssl_issuer' => 'Emissor interno',
            'domain_name' => 'loja.com.br', 'domain_expires_at' => now()->addDays(200),
        ]);
        DB::table('stores')->insert([
            'client_id' => $this->clientId, 'external_id' => 'LOJ-2', 'name' => 'Outlet', 'url' => 'https://outlet.com.br',
            'ssl_valid_to' => now()->addDays(100), 'ssl_error' => 'Certificado inválido (não confiável ou de outro domínio)',
            'domain_expires_at' => now()->subDays(2),
        ]);
    }

    private function panel(string $query, ?string $key = self::KEY)
    {
        return $this->withHeaders($key ? ['Authorization' => "Bearer $key"] : [])->getJson("/api/integration/client-panel?$query");
    }

    public function test_ecommerce_busca_painel_com_dominio_ssl_e_replicacao_sem_dados_internos(): void
    {
        $r = $this->panel('client=CLI-1')->assertOk();
        $r->assertJsonPath('client', 'Loja Teste');
        $r->assertJsonPath('stores.0.name', 'Loja principal');
        $r->assertJsonPath('stores.0.ssl.state', 'expiring');
        $r->assertJsonPath('stores.0.domain.state', 'ok');
        $r->assertJsonPath('stores.0.domain.name', 'loja.com.br');
        $r->assertJsonPath('stores.1.ssl.state', 'invalid');
        $r->assertJsonPath('stores.1.domain.state', 'expired');
        $this->assertContains($r->json('stores.0.replication.send.status'), Replication::STATUSES);
        $this->assertContains($r->json('stores.0.replication.receive.status'), Replication::STATUSES);

        $body = $r->getContent();
        foreach (['segredo@cliente.com', 'Emissor interno', 'não confiável', '"id"'] as $interno) {
            $this->assertStringNotContainsString($interno, $body);
        }

        // também pela loja
        $this->panel('store=LOJ-2')->assertOk()->assertJsonPath('client', 'Loja Teste');
    }

    public function test_sem_chave_ou_chave_errada_nao_entra(): void
    {
        $this->panel('client=CLI-1', null)->assertStatus(401);
        $this->panel('client=CLI-1', 'errada')->assertStatus(401);
        $this->panel('client=NAO-EXISTE')->assertNotFound();
        $this->panel('')->assertStatus(422);

        config(['monitorly.ecommerce_api_token' => '']);
        $this->panel('client=CLI-1', '')->assertStatus(503);
    }

    public function test_equipe_ve_a_previa_do_painel(): void
    {
        $this->getJson("/api/clients/{$this->clientId}/panel")->assertStatus(401);
        $this->actingAs(User::create(['name' => 'S', 'email' => 's@teste.com', 'password' => 'senha12345', 'role' => 'support']));
        $this->getJson("/api/clients/{$this->clientId}/panel")->assertOk()->assertJsonPath('stores.0.domain.state', 'ok');
    }

    public function test_replicacao_por_http_e_status_pelo_tempo(): void
    {
        config(['monitorly.replication_source' => 'http', 'monitorly.replication_source_url' => 'https://replicacao.test/status']);
        Http::fake(['replicacao.test/*' => Http::response([
            'send' => ['lastAt' => now()->subMinutes(3)->toIso8601String(), 'pending' => 2, 'error' => 'senha do banco 10.0.0.5'],
            'receive' => ['status' => 'stopped', 'lastAt' => now()->subHours(3)->toIso8601String()],
        ])]);

        $r = Replication::forStore('CLI-1', 'LOJ-1');
        $this->assertSame('ok', $r['send']['status']);
        $this->assertSame(2, $r['send']['pending']);
        $this->assertArrayNotHasKey('error', $r['send']);
        $this->assertSame('parado', $r['receive']['status']);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'client=CLI-1') && str_contains($req->url(), 'store=LOJ-1'));

        $this->assertSame('atrasado', Replication::normalize(['lastAt' => now()->subMinutes(30)->toIso8601String()])['status']);
        $this->assertSame('desconhecido', Replication::normalize(null)['status']);
    }

    public function test_replicacao_fora_do_ar_mostra_desconhecido(): void
    {
        config(['monitorly.replication_source' => 'http', 'monitorly.replication_source_url' => 'https://replicacao.test/status']);
        Http::fake(['replicacao.test/*' => Http::response('erro', 500)]);
        $r = Replication::forStore('CLI-9', null);
        $this->assertSame('desconhecido', $r['send']['status']);
        $this->assertSame('desconhecido', $r['receive']['status']);
    }
}
