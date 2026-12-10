<?php

namespace App\Http\Controllers;

use App\Alerts\AlertDispatcher;
use App\Models\User;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Tudo aqui exige perfil Administrador (ver routes/web.php). */
class AdminController
{
    // ---------- Funcionários
    public function users()
    {
        return array_map(function ($u) {
            $u->alerts = $u->alerts ? explode(',', $u->alerts) : [];

            return $u;
        }, DB::select(<<<'SQL'
            SELECT u.id, u.name, u.email, u.role, u.active, u.last_login_at, u.created_at, string_agg(a.type, ',') AS alerts
            FROM users u LEFT JOIN alert_subscriptions a ON a.user_id=u.id GROUP BY u.id ORDER BY u.name
        SQL));
    }

    private function userRules(?int $id = null): array
    {
        return [
            'name' => 'required|string|min:2|max:120',
            'email' => ['required', 'email', 'max:200', Rule::unique('users', 'email')->ignore($id)],
            'role' => 'required|in:admin,support',
            'active' => 'sometimes|boolean',
            'alerts' => 'present|array',
            'alerts.*' => Rule::in(array_keys(Settings::ALERT_TYPES)),
        ];
    }

    private function saveAlerts(int $userId, array $alerts): void
    {
        DB::table('alert_subscriptions')->where('user_id', $userId)->delete();
        foreach (array_unique($alerts) as $t) {
            DB::table('alert_subscriptions')->insert(['user_id' => $userId, 'type' => $t]);
        }
    }

    public function createUser(Request $request)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate($this->userRules() + ['password' => 'nullable|string|min:8|max:200']);
        $password = $data['password'] ?? Str::password(12, symbols: false);
        $user = DB::transaction(function () use ($data, $password) {
            $u = User::create([
                'name' => $data['name'], 'email' => $data['email'], 'password' => $password, 'role' => $data['role'],
                'active' => $data['active'] ?? true, 'must_change_password' => true,
            ]);
            $this->saveAlerts($u->id, $data['alerts']);

            return $u;
        });
        Audit::log('cadastrou_funcionario', 'user', $user->id, ['name' => $data['name'], 'email' => $data['email'], 'role' => $data['role']]);

        // senha provisória é mostrada uma única vez para o admin repassar
        return response()->json([...$user->only(['id', 'name', 'email', 'role', 'active']), 'temporaryPassword' => isset($data['password']) ? null : $password], 201);
    }

    public function updateUser(Request $request, int $id)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate($this->userRules($id));
        $active = $data['active'] ?? true;
        abort_if($id === $request->user()->id && ($data['role'] !== 'admin' || ! $active), 400, 'Você não pode remover seu próprio acesso de administrador');
        $user = User::findOrFail($id);
        DB::transaction(function () use ($user, $data, $active) {
            $user->update(['name' => $data['name'], 'email' => $data['email'], 'role' => $data['role'], 'active' => $active]);
            $this->saveAlerts($user->id, $data['alerts']);
        });
        Audit::log('editou_funcionario', 'user', $id, $data);

        return $user->only(['id', 'name', 'email', 'role', 'active']);
    }

    public function resetPassword(int $id)
    {
        $user = User::findOrFail($id);
        $password = Str::password(12, symbols: false);
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
        Audit::log('resetou_senha', 'user', $id);

        return ['temporaryPassword' => $password];
    }

    // ---------- Configurações
    public function settings()
    {
        return [
            'settings' => Settings::all(),
            'alertTypes' => array_map(fn ($t, $l) => ['type' => $t, 'label' => $l], array_keys(Settings::ALERT_TYPES), Settings::ALERT_TYPES),
            'channels' => ['email' => AlertDispatcher::emailConfigured(), 'discord' => AlertDispatcher::discordConfigured()],
            'clientSource' => config('monitorly.client_source'),
        ];
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate(Settings::RULES);
        Settings::save($data);
        Audit::log('alterou_configuracoes', 'settings', 'main', $data);

        return Settings::all();
    }

    public function testChannel(Request $request, AlertDispatcher $dispatcher)
    {
        $data = $request->validate(['channel' => 'required|in:email,discord']);
        try {
            $dispatcher->sendTest($data['channel'], $request->user()->email);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }

        return ['ok' => true];
    }

    public function alerts()
    {
        return DB::select('SELECT id, type, title, status, attempts, last_error, created_at, sent_at FROM alerts ORDER BY created_at DESC LIMIT 100');
    }

    // ---------- Auditoria
    public function audit(Request $request)
    {
        $limit = min((int) $request->query('limit', 100) ?: 100, 500);

        return array_map(function ($r) {
            $r->details = $r->details ? json_decode($r->details) : null;

            return $r;
        }, DB::select('SELECT a.*, u.name AS user_name FROM audit_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.created_at DESC LIMIT ?', [$limit]));
    }
}
