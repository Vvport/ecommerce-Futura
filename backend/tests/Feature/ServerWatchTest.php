<?php

namespace Tests\Feature;

use App\Models\User;
use App\Servers\ServerWatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ServerWatchTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private int $serverId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'a@teste.com', 'password' => 'senha12345', 'role' => 'admin']));
        $r = $this->postJson('/api/servers', ['name' => 'Servidor principal'])->assertCreated();
        $this->token = $r->json('token');
        $this->serverId = $r->json('id');
        auth()->forgetGuards();
    }

    private function report(array $over = []): \Illuminate\Testing\TestResponse
    {
        $p = array_replace_recursive([
            'agent_version' => '1.0', 'hostname' => 'web01', 'window_seconds' => 60, 'requests' => 200, 'unique_ips' => 40,
            'status' => ['2xx' => 190, '3xx' => 5, '4xx' => 5, '5xx' => 0],
            'top_ips' => [['ip' => '200.1.1.1', 'count' => 20]], 'login_posts' => 1, 'login_top' => [['ip' => '200.1.1.2', 'count' => 1]],
            'scans' => 0, 'scan_top' => [], 'scan_examples' => [], 'log_errors' => [],
            'system' => ['load1' => 0.5, 'cpus' => 4, 'mem_used_pct' => 50, 'disk_used_pct' => 40, 'connections' => 30, 'syn_recv' => 0],
        ], $over);

        return $this->withToken($this->token)->postJson('/api/agent/report', $p);
    }

    public function test_token_errado_e_recusado(): void
    {
        $this->withToken('errado')->postJson('/api/agent/report', ['window_seconds' => 60, 'requests' => 1, 'unique_ips' => 1])->assertStatus(401);
        $this->assertSame(64, strlen(DB::table('servers')->value('token_hash'))); // token não fica guardado em texto
    }

    public function test_trafego_normal_nao_alerta(): void
    {
        $this->report()->assertOk()->assertJsonPath('findings', []);
        $this->assertSame('ok', DB::table('servers')->value('status'));
        $this->assertSame(0, DB::table('alerts')->count());
    }

    public function test_ddos_alerta_uma_vez_e_fecha_quando_passa(): void
    {
        $attack = ['requests' => 9000, 'unique_ips' => 3000, 'top_ips' => [['ip' => '45.1.1.1', 'count' => 900]]];
        $this->report($attack)->assertOk()->assertJsonPath('findings', ['ddos', 'ip_flood']);
        $this->report($attack)->assertOk();
        $this->assertSame('attack', DB::table('servers')->value('status'));
        $this->assertSame(2, DB::table('alerts')->where('type', 'server_attack')->count()); // um por achado, sem repetir
        $this->assertSame('critical', DB::table('alerts')->where('dedupe_key', 'like', 'server:%')->orderBy('id')->value('level'));
        $this->assertSame($this->serverId, DB::table('alerts')->value('server_id'));
        $this->assertSame(2, DB::table('server_findings')->where('kind', 'ddos')->value('seen_count'));

        // passou, mas só fecha depois de 5 minutos sem aparecer
        $this->report()->assertOk();
        $this->assertNull(DB::table('server_findings')->where('kind', 'ddos')->value('ended_at'));
        DB::table('server_findings')->update(['last_seen_at' => now()->subMinutes(6)]);
        $this->report()->assertOk();
        $this->assertNotNull(DB::table('server_findings')->where('kind', 'ddos')->value('ended_at'));
        $this->assertSame('ok', DB::table('servers')->value('status'));
    }

    public function test_ddos_relativo_ao_normal(): void
    {
        // loja movimentada: o normal é 300 acessos/min. Limite = max(600, 300 x 5) = 1500
        $rows = [];
        for ($i = 0; $i < 80; $i++) {
            $rows[] = ['server_id' => $this->serverId, 'received_at' => now()->subMinutes(20 + $i), 'window_seconds' => 60, 'requests' => 300, 'rpm' => 300, 'unique_ips' => 90];
        }
        DB::table('server_reports')->insert($rows);
        $this->report(['requests' => 1000])->assertJsonPath('findings', []); // promoção, não ataque
        $this->report(['requests' => 1600])->assertJsonPath('findings', ['ddos']);
        // janela de 2 min com 3200 acessos = 1600/min
        $this->report(['window_seconds' => 120, 'requests' => 3200])->assertJsonPath('findings', ['ddos']);
        $this->assertSame(1600, DB::table('server_reports')->orderByDesc('id')->value('rpm'));
        // agente rodado à mão 5 s depois: não extrapola
        $this->report(['window_seconds' => 5, 'requests' => 100, 'top_ips' => [['ip' => '1.1.1.1', 'count' => 50]]])->assertJsonPath('findings', []);
        $this->assertSame(100, DB::table('server_reports')->orderByDesc('id')->value('rpm'));
    }

    public function test_forca_bruta_varredura_e_servidor(): void
    {
        $this->report([
            'login_posts' => 80, 'login_top' => [['ip' => '91.2.2.2', 'count' => 75]],
            'scans' => 40, 'scan_top' => [['ip' => '185.3.3.3', 'count' => 40]], 'scan_examples' => ['GET /.env', 'GET /wp-login.php'],
            'status' => ['5xx' => 100],
            'system' => ['load1' => 12, 'cpus' => 4, 'disk_used_pct' => 96, 'syn_recv' => 500],
            'log_errors' => ['sem permissão ou não existe: /var/log/nginx/access.log'],
        ])->assertOk()->assertJsonPath('findings', ['brute_force', 'scan', 'errors_5xx', 'syn_flood', 'overload', 'disk', 'log_unreadable']);
        $this->assertStringContainsString('91.2.2.2', DB::table('server_findings')->where('kind', 'brute_force')->value('message'));
    }

    public function test_agente_parado_alerta_e_volta(): void
    {
        $this->report()->assertOk();
        DB::table('servers')->update(['last_report_at' => now()->subMinutes(7)]);
        app(ServerWatch::class)->checkSilent();
        app(ServerWatch::class)->checkSilent();
        $this->assertSame('silent', DB::table('servers')->value('status'));
        $this->assertSame(1, DB::table('alerts')->count());

        $this->report()->assertOk();
        $this->assertSame('ok', DB::table('servers')->value('status'));
        $this->assertNotNull(DB::table('server_findings')->where('kind', 'silent')->value('ended_at'));
    }

    public function test_tela_e_permissoes(): void
    {
        $this->report(['requests' => 9000]);
        $this->actingAs(User::create(['name' => 'Suporte', 'email' => 's@teste.com', 'password' => 'senha12345', 'role' => 'support']));
        $this->getJson('/api/servers')->assertOk()->assertJsonPath('0.status', 'attack')->assertJsonPath('0.last.rpm', 9000);
        $this->getJson("/api/servers/{$this->serverId}")->assertOk()->assertJsonPath('findings.0.kind', 'ddos')->assertJsonPath('last.top_ips.0.ip', '200.1.1.1');
        $this->getJson("/api/servers/{$this->serverId}/series")->assertOk()->assertJsonPath('0.rpm', 9000);
        $this->postJson('/api/servers', ['name' => 'x'])->assertStatus(403);
        $this->get('/api/agent/script')->assertOk();
    }
}
