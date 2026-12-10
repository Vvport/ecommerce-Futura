<?php

use App\Http\Middleware\EnsureActive;
use App\Http\Middleware\EnsureRole;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            RateLimiter::for('api', fn (Request $r) => Limit::perMinute(600)->by($r->user()?->id ?: $r->ip()));
            RateLimiter::for('agent', fn (Request $r) => Limit::perMinute(30)->by(hash('sha256', (string) $r->bearerToken())));
            // sonda de outro local: pede tarefas a cada ~10s e manda resultados
            RateLimiter::for('probe', fn (Request $r) => Limit::perMinute(120)->by(hash('sha256', (string) $r->bearerToken())));
            RateLimiter::for('integration', fn (Request $r) => Limit::perMinute(300)->by($r->ip()));
            // limite de tentativas de login (força bruta)
            RateLimiter::for('login', fn (Request $r) => Limit::perMinutes(15, 10)->by($r->ip())->response(
                fn () => response()->json(['error' => 'Muitas tentativas. Aguarde 15 minutos.'], 429),
            ));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*'); // atrás do nginx
        $middleware->validateCsrfTokens(except: ['api/agent/*', 'api/probe/*']); // agente e sondas usam token, não sessão
        $middleware->alias(['role' => EnsureRole::class, 'active' => EnsureActive::class]);
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        // respostas de erro no formato { error: "..." } que o painel entende
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['error' => 'Dados inválidos', 'details' => collect($e->errors())->flatten()->values()], 422);
            }
        });
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['error' => 'Não autenticado'], 401);
            }
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->is('api/*')) {
                $msg = $e->getMessage() ?: match ($e->getStatusCode()) {
                    404 => 'Não encontrado', 403 => 'Sem permissão', 419 => 'Sessão expirada, recarregue a página', default => 'Erro',
                };

                return response()->json(['error' => $msg], $e->getStatusCode());
            }
        });
    })->create();
