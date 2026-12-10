<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Derruba a sessão de quem foi desativado enquanto estava logado. */
class EnsureActive
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && ! $request->user()->active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return response()->json(['error' => 'Acesso desativado'], 401);
        }

        return $next($request);
    }
}
