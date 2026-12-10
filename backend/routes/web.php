<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\AuthController;
use App\ClientPanel\ClientPanel;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\ProbeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ServerController;
use App\Http\Controllers\StoreController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
 * API do painel. Fica no grupo "web" para usar sessão com cookie seguro
 * (httpOnly, SameSite) e proteção contra CSRF do Laravel.
 */
Route::prefix('api')->middleware('throttle:api')->group(function () {
    Route::get('health', fn () => ['ok' => (bool) DB::selectOne('SELECT 1 AS ok')->ok]);

    // Agente do servidor (autenticado pelo token, sem sessão)
    Route::post('agent/report', [AgentController::class, 'report'])->middleware('throttle:agent');
    Route::get('agent/script', [AgentController::class, 'script']);

    // Sonda de outro local (teste de outros lugares), autenticada pelo token
    Route::get('probe/tasks', [ProbeController::class, 'tasks'])->middleware('throttle:probe');
    Route::post('probe/results', [ProbeController::class, 'results'])->middleware('throttle:probe');
    Route::get('probe/script', [ProbeController::class, 'script']);

    // E-commerce: painel do cliente para mostrar no admin da loja (chave ECOMMERCE_API_TOKEN)
    Route::get('integration/client-panel', [IntegrationController::class, 'clientPanel'])->middleware('throttle:integration');

    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('auth/logout', [AuthController::class, 'logout']);

    Route::middleware(['auth', 'active'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/password', [AuthController::class, 'password']);

        Route::get('dashboard/summary', [DashboardController::class, 'summary']);
        Route::get('dashboard/series', [DashboardController::class, 'series']);
        Route::get('dashboard/events', [DashboardController::class, 'events']);

        Route::get('clients', [ClientController::class, 'index']);
        Route::get('clients/{id}', [ClientController::class, 'show'])->whereNumber('id');
        // prévia do painel que o cliente vê no admin do e-commerce
        Route::get('clients/{id}/panel', fn (int $id) => ClientPanel::build($id) ?? abort(404, 'Cliente não encontrado'))->whereNumber('id');

        Route::get('stores', [StoreController::class, 'index']);
        Route::get('stores/{id}', [StoreController::class, 'show'])->whereNumber('id');
        Route::get('stores/{id}/checks', [StoreController::class, 'checks'])->whereNumber('id');
        Route::get('stores/{id}/series', [StoreController::class, 'series'])->whereNumber('id');
        Route::get('stores/{id}/timeline', [StoreController::class, 'timeline'])->whereNumber('id');
        Route::get('stores/{id}/domain', [StoreController::class, 'domain'])->whereNumber('id');
        Route::get('stores/{id}/pagespeed', [StoreController::class, 'pagespeed'])->whereNumber('id');
        Route::post('stores/{id}/pagespeed', [StoreController::class, 'pagespeedRun'])->whereNumber('id')->middleware('throttle:10,1');
        Route::get('stores/{id}/content', [StoreController::class, 'content'])->whereNumber('id');
        Route::post('stores/{id}/content/{changeId}/accept', [StoreController::class, 'contentAccept'])->whereNumber(['id', 'changeId']);
        Route::get('stores/{id}/locations', [ProbeController::class, 'storeLocations'])->whereNumber('id');
        Route::post('stores/{id}/check-now', [StoreController::class, 'checkNow'])->whereNumber('id');

        Route::get('servers', [ServerController::class, 'index']);
        Route::get('servers/{id}', [ServerController::class, 'show'])->whereNumber('id');
        Route::get('servers/{id}/series', [ServerController::class, 'series'])->whereNumber('id');

        Route::get('probes', [ProbeController::class, 'index']);

        Route::get('incidents', [IncidentController::class, 'index']);
        Route::get('incidents/{id}', [IncidentController::class, 'show'])->whereNumber('id');
        Route::patch('incidents/{id}', [IncidentController::class, 'update'])->whereNumber('id');
        Route::post('incidents/{id}/comments', [IncidentController::class, 'comment'])->whereNumber('id');

        Route::get('reports/summary', [ReportController::class, 'summary']);
        Route::get('reports/series', [ReportController::class, 'series']);
        Route::get('reports/client/{id}/pdf', [ReportController::class, 'pdf'])->whereNumber('id');

        Route::get('team', fn () => DB::select('SELECT id, name, role FROM users WHERE active ORDER BY name'));

        // ---- Somente administrador
        Route::middleware('role:admin')->group(function () {
            Route::patch('clients/{id}', [ClientController::class, 'update'])->whereNumber('id');
            Route::post('clients/sync', [ClientController::class, 'sync']);
            Route::post('stores', [StoreController::class, 'store']);
            Route::patch('stores/{id}', [StoreController::class, 'update'])->whereNumber('id');
            Route::delete('stores/{id}', [StoreController::class, 'destroy'])->whereNumber('id');

            Route::post('servers', [ServerController::class, 'store']);
            Route::patch('servers/{id}', [ServerController::class, 'update'])->whereNumber('id');
            Route::post('servers/{id}/token', [ServerController::class, 'token'])->whereNumber('id');
            Route::delete('servers/{id}', [ServerController::class, 'destroy'])->whereNumber('id');

            Route::post('probes', [ProbeController::class, 'store']);
            Route::patch('probes/{id}', [ProbeController::class, 'update'])->whereNumber('id');
            Route::post('probes/{id}/token', [ProbeController::class, 'token'])->whereNumber('id');
            Route::delete('probes/{id}', [ProbeController::class, 'destroy'])->whereNumber('id');

            Route::get('admin/users', [AdminController::class, 'users']);
            Route::post('admin/users', [AdminController::class, 'createUser']);
            Route::put('admin/users/{id}', [AdminController::class, 'updateUser'])->whereNumber('id');
            Route::post('admin/users/{id}/reset-password', [AdminController::class, 'resetPassword'])->whereNumber('id');
            Route::get('admin/settings', [AdminController::class, 'settings']);
            Route::put('admin/settings', [AdminController::class, 'saveSettings']);
            Route::post('admin/settings/test', [AdminController::class, 'testChannel']);
            Route::get('admin/notifications', [AdminController::class, 'alerts']);
            Route::get('admin/audit', [AdminController::class, 'audit']);
        });
    });

    Route::any('{any}', fn () => response()->json(['error' => 'Rota não encontrada'], 404))->where('any', '.*');
});
