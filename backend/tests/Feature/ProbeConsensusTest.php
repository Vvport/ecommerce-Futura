<?php

namespace Tests\Feature;

use App\Models\User;
use App\Monitor\Runner;
use App\Probes\Consensus;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\LocalServer;
use Tests\TestCase;

/** Teste de outros lugares: só marca Offline quando a maioria dos locais concorda. */
class ProbeConsensusTest extends TestCase
{
    use LocalServer, RefreshDatabase;

    private int $storeId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['monitorly.allow_private_targets' => true]);
        static::startServer();
        Settings::save([...Settings::DEFAULTS, 'retries' => 0]);
        $clientId = DB::table('clients')->insertGetId(['external_id' => 'T1', 'name' => 'Cliente Teste']);
        $this->storeId = $this->newStore($clientId, 'Loja Teste');
    }

    public static function tearDownAfterClass(): void
    {
        static::stopServer();
    }

    private function newStore(int $clientId, string $name): int
    {
        return DB::table('stores')->insertGetId(['client_id' => $clientId, 'name' => $name, 'url' => static::$base.'/dynamic', 'active' => true]);
    }

    /** Cadastra sondas pelo painel e faz cada uma dar sinal (pedir tarefas). */
    private function probes(int $n): array
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'a@teste.com', 'password' => 'senha12345', 'role' => 'admin']));
        $tokens = [];
        for ($i = 1; $i <= $n; $i++) {
            $tokens[] = $this->postJson('/api/probes', ['name' => "Sonda $i", 'city' => "Cidade $i"])->assertCreated()->json('token');
        }
        auth()->forgetGuards();
        foreach ($tokens as $t) {
            $this->withToken($t)->getJson('/api/probe/tasks')->assertOk();
        }

        return $tokens;
    }

    private function mainCheck(int $storeId, string $mode): array
    {
        static::setMode($mode);
        $store = DB::selectOne('SELECT s.*, c.name AS client_name FROM stores s JOIN clients c ON c.id=s.client_id WHERE s.id=?', [$storeId]);

        return (new Runner)->runCheck($store);
    }

    private function answer(string $token, int $storeId, bool $ok): array
    {
        $tasks = $this->withToken($token)->getJson('/api/probe/tasks')->assertOk()->json('confirm');
        $this->assertContains($storeId, array_column($tasks, 'id'), 'a sonda deveria receber o pedido de confirmação');
        $res = $ok ? ['http_code' => 200, 'response_ms' => 150] : ['http_code' => null, 'response_ms' => 10000, 'error_type' => 'timeout', 'error_message' => 'Tempo esgotado'];

        return $this->withToken($token)->postJson('/api/probe/results', ['results' => [['store_id' => $storeId, 'purpose' => 'confirm', ...$res]]])->assertOk()->json();
    }

    private function store(): object
    {
        return DB::table('stores')->where('id', $this->storeId)->first();
    }

    public function test_sem_sondas_funciona_como_antes(): void
    {
        $r = $this->mainCheck($this->storeId, '503');
        $this->assertArrayNotHasKey('deferred', $r);
        $this->assertSame('offline', $this->store()->status);
        $this->assertSame(1, DB::table('incidents')->count());
    }

    public function test_servidor_principal_falhou_mas_sondas_acessaram_nao_da_alarme(): void
    {
        [$a, $b] = $this->probes(2);
        $r = $this->mainCheck($this->storeId, '503');
        $this->assertTrue($r['deferred']);
        $this->assertNotNull($this->store()->confirm_requested_at);
        $this->assertSame('unknown', $this->store()->status); // ainda não decidiu

        $this->assertSame(0, $this->answer($a, $this->storeId, true)['decided']); // falta a outra sonda
        $this->assertSame(1, $this->answer($b, $this->storeId, true)['decided']);

        $s = $this->store();
        $this->assertSame('online', $s->status);
        $this->assertNull($s->confirm_requested_at);
        $this->assertStringContainsString('Servidor principal', $s->status_reason);
        $this->assertSame(0, DB::table('incidents')->count());
        $this->assertSame(0, DB::table('alerts')->where('type', 'offline')->count());
        $check = DB::table('checks')->first();
        $this->assertTrue((bool) $check->main_overruled);
        $this->assertSame(1, json_decode($check->votes)->offline);
        $this->assertSame(3, json_decode($check->votes)->total);
    }

    public function test_maioria_nao_acessou_marca_offline_e_avisa(): void
    {
        [$a, $b] = $this->probes(2);
        $this->mainCheck($this->storeId, '503');
        $this->answer($a, $this->storeId, false);
        $this->answer($b, $this->storeId, true);

        $s = $this->store();
        $this->assertSame('offline', $s->status);
        $this->assertStringContainsString('confirmado por 2 de 3 locais', $s->status_reason);
        $this->assertSame(1, DB::table('incidents')->count());
        $this->assertSame(1, DB::table('alerts')->where('type', 'offline')->count());
    }

    public function test_sonda_que_nao_responde_decide_no_tempo_limite(): void
    {
        [$a] = $this->probes(2);
        $this->mainCheck($this->storeId, '503');
        $this->answer($a, $this->storeId, false);
        $this->assertSame('unknown', $this->store()->status); // esperando a segunda

        DB::update("UPDATE stores SET confirm_requested_at = confirm_requested_at - interval '2 minutes'");
        DB::update("UPDATE probe_checks SET checked_at = checked_at - interval '2 minutes'");
        $this->assertSame(1, Consensus::resolvePending());
        $this->assertSame('offline', $this->store()->status); // 2 de 2 que responderam
    }

    public function test_loja_esperando_confirmacao_nao_entra_de_novo_na_fila(): void
    {
        $this->probes(1);
        $this->mainCheck($this->storeId, '503');
        DB::update('UPDATE stores SET next_check_at = now() - interval \'1 minute\'');
        $this->artisan('monitorly:dispatch-checks')->assertSuccessful();
        $this->assertSame(0, DB::table('jobs')->count() + DB::table('checks')->count());
    }

    public function test_sonda_sem_sinal_sai_da_votacao_e_avisa(): void
    {
        [$a] = $this->probes(1);
        DB::update("UPDATE probes SET last_seen_at = now() - interval '10 minutes'");
        Consensus::checkSilent();
        $this->assertSame('silent', DB::table('probes')->value('status'));
        $this->assertSame(1, DB::table('alerts')->where('type', 'probe_problem')->count());

        // sem sondas vivas: decide na hora só com o servidor principal
        $this->assertArrayNotHasKey('deferred', $this->mainCheck($this->storeId, '503'));
        $this->assertSame('offline', $this->store()->status);

        // voltou
        $this->withToken($a)->getJson('/api/probe/tasks')->assertOk();
        $this->assertSame('ok', DB::table('probes')->value('status'));
    }

    public function test_varias_lojas_falhando_so_do_servidor_principal_avisa_problema_de_internet(): void
    {
        [$a] = $this->probes(1);
        $clientId = DB::table('clients')->value('id');
        $ids = [$this->storeId, $this->newStore($clientId, 'Loja 2'), $this->newStore($clientId, 'Loja 3')];
        foreach ($ids as $id) {
            $this->mainCheck($id, '503');
            $this->answer($a, $id, true); // 1 de 2 fora = empate, não derruba
        }
        $this->assertSame(3, DB::table('stores')->where('status', 'online')->count());
        $this->assertSame(1, DB::table('alerts')->where('dedupe_key', 'main_internet')->count());
    }

    public function test_rotina_tela_da_loja_e_token(): void
    {
        $this->withToken('errado')->getJson('/api/probe/tasks')->assertStatus(401);
        [$a] = $this->probes(1);
        $routine = $this->withToken($a)->getJson('/api/probe/tasks')->json('routine');
        $this->assertSame([$this->storeId], array_column($routine, 'id'));
        $this->withToken($a)->postJson('/api/probe/results', ['results' => [['store_id' => $this->storeId, 'purpose' => 'routine', 'http_code' => 200, 'response_ms' => 90]]])->assertOk();
        $this->assertSame([], $this->withToken($a)->getJson('/api/probe/tasks')->json('routine')); // já testou, só daqui a 5 min

        $this->actingAs(User::first());
        $loc = $this->getJson("/api/stores/{$this->storeId}/locations")->assertOk()->json();
        $this->assertTrue($loc['enabled']);
        $this->assertSame(['Servidor principal', 'Sonda 1 (Cidade 1)'], array_column($loc['locations'], 'name'));
        $this->assertSame('online', $loc['locations'][1]['status']);
        $this->assertSame(64, strlen(DB::table('probes')->value('token_hash')));
    }
}
