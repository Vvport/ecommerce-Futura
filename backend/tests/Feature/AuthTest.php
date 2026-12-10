<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'email' => "$role@teste.com", 'password' => 'senha12345', 'role' => $role]);
    }

    public function test_login_e_senha_errada(): void
    {
        $this->user('support');
        $this->postJson('/api/auth/login', ['email' => 'support@teste.com', 'password' => 'errada'])->assertStatus(401);
        $this->postJson('/api/auth/login', ['email' => 'SUPPORT@teste.com', 'password' => 'senha12345'])->assertOk()->assertJsonPath('role', 'support');
        $this->assertDatabaseHas('audit_log', ['action' => 'login_falhou']);
    }

    public function test_sem_login_nao_acessa(): void
    {
        $this->getJson('/api/dashboard/summary')->assertStatus(401);
    }

    public function test_suporte_nao_acessa_area_de_admin(): void
    {
        $this->actingAs($this->user('support'));
        $this->getJson('/api/dashboard/summary')->assertOk();
        $this->getJson('/api/incidents')->assertOk();
        $this->getJson('/api/admin/users')->assertStatus(403);
        $this->postJson('/api/clients/sync')->assertStatus(403);
    }

    public function test_admin_cadastra_funcionario_com_senha_provisoria(): void
    {
        $this->actingAs($this->user('admin'));
        $r = $this->postJson('/api/admin/users', ['name' => 'Ana', 'email' => 'ana@teste.com', 'role' => 'support', 'alerts' => ['offline']])->assertStatus(201);
        $this->assertNotEmpty($r->json('temporaryPassword'));
        $this->assertDatabaseHas('alert_subscriptions', ['type' => 'offline']);
        $this->assertDatabaseHas('audit_log', ['action' => 'cadastrou_funcionario']);
    }

    public function test_usuario_desativado_perde_acesso(): void
    {
        $u = $this->user('support');
        $u->update(['active' => false]);
        $this->actingAs($u)->getJson('/api/dashboard/summary')->assertStatus(401);
    }
}
