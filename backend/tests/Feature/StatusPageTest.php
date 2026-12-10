<?php

namespace Tests\Feature;

use App\Models\User;
use App\Replication\Replication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StatusPageTest extends TestCase
{
    use RefreshDatabase;

    private int $clientId;

    protected function setUp(): void
    {
        parent::setUp();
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

    private function admin(string $role = 'admin'): User
    {
        return User::firstOrCreate(['email' => "$role@teste.com"], ['name' => 'A', 'password' => 'senha12345', 'role' => $role]);
    }

    private function link(): string
    {
        $this->actingAs($this->admin());
        $url = $this->postJson("/api/clients/{$this->clientId}/status-link")->assertOk()->json('url');
        $this->app['auth']->forgetGuards();

        return substr($url, strrpos($url, '/') + 1);
    }

    public function test_painel_publico_mostra_dominio_ssl_e_replicacao_sem_dados_internos(): void
    {
        $token = $this->link();
        $r = $this->getJson("/api/public/status/$token")->assertOk()->assertHeader('X-Robots-Tag');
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
        foreach (['segredo@cliente.com', 'Emissor interno', 'não confiável', 'CLI-1', 'LOJ-1', '"id"'] as $interno) {
            $this->assertStringNotContainsString($interno, $body);
        }
    }

    public function test_link_errado_desligado_ou_trocado_nao_abre(): void
    {
        $this->getJson('/api/public/status/'.str_repeat('a', 40))->assertNotFound();
        $this->getJson('/api/public/status/curto')->assertNotFound();

        $old = $this->link();
        $new = $this->link();
        $this->getJson("/api/public/status/$old")->assertNotFound();
        $this->getJson("/api/public/status/$new")->assertOk();

        $this->actingAs(User::where('role', 'admin')->first());
        $this->deleteJson("/api/clients/{$this->clientId}/status-link")->assertOk();
        $this->getJson("/api/public/status/$new")->assertNotFound();
        $this->assertDatabaseHas('audit_log', ['action' => 'desligou_link_painel_cliente']);
    }

    public function test_suporte_ve_o_link_mas_so_admin_gera(): void
    {
        $this->link();
        $this->actingAs($this->admin('support'));
        $this->postJson("/api/clients/{$this->clientId}/status-link")->assertStatus(403);
        $this->assertStringContainsString('/status/', $this->getJson("/api/clients/{$this->clientId}")->json('status_url'));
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
