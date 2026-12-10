<?php

namespace Tests\Feature;

use App\Monitor\Runner;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\LocalServer;
use Tests\TestCase;

/** Ciclo completo: online → lenta → offline → volta. */
class IncidentLifecycleTest extends TestCase
{
    use LocalServer, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['monitorly.allow_private_targets' => true]);
        static::startServer();
        Settings::save([...Settings::DEFAULTS, 'retryDelaySeconds' => 1]);
    }

    public static function tearDownAfterClass(): void
    {
        static::stopServer();
    }

    private function step(int $storeId, string $mode): string
    {
        static::setMode($mode);
        $store = DB::selectOne('SELECT s.*, c.name AS client_name FROM stores s JOIN clients c ON c.id=s.client_id WHERE s.id=?', [$storeId]);

        return (new Runner)->runCheck($store)['classification']['status'];
    }

    public function test_ciclo_do_incidente(): void
    {
        $clientId = DB::table('clients')->insertGetId(['external_id' => 'T1', 'name' => 'Cliente Teste']);
        $storeId = DB::table('stores')->insertGetId(['client_id' => $clientId, 'name' => 'Loja Teste', 'url' => static::$base.'/dynamic', 'slow_threshold_ms' => 200, 'active' => false]);

        $this->assertSame('online', $this->step($storeId, 'ok'));
        $this->assertSame(0, DB::table('incidents')->count());

        $this->assertSame('unstable', $this->step($storeId, 'slow'));
        $inc = DB::table('incidents')->first();
        $this->assertSame('warning', $inc->severity);

        $this->assertSame('offline', $this->step($storeId, '503'));
        $this->assertSame('offline', $this->step($storeId, '503'));
        $inc = DB::table('incidents')->first();
        $this->assertSame('critical', $inc->severity);
        $this->assertSame(1, DB::table('incidents')->count());

        $this->assertSame('online', $this->step($storeId, 'ok'));
        $inc = DB::table('incidents')->first();
        $this->assertNotNull($inc->recovered_at);
        $this->assertSame('resolvido', $inc->status);
        $this->assertNotNull($inc->duration_seconds);

        // alertas: lentidão, offline, incidente crítico e recuperação (sem repetir o offline)
        $this->assertEqualsCanonicalizing(['slow', 'offline', 'critical_incident', 'recovered'], DB::table('alerts')->pluck('type')->all());
        $this->assertSame(3, DB::table('checks')->where('store_id', $storeId)->where('status', '<>', 'online')->count());
        $this->assertSame(3, DB::table('checks')->where('store_id', $storeId)->where('status', 'offline')->value('attempts'));
    }
}
