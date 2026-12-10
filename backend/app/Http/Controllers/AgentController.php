<?php

namespace App\Http\Controllers;

use App\Servers\ServerWatch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Endpoints usados pelo agente instalado no servidor (sem login, autenticado pelo token). */
class AgentController
{
    public function report(Request $request, ServerWatch $watch)
    {
        $token = (string) $request->bearerToken();
        $server = $token !== '' ? DB::selectOne('SELECT * FROM servers WHERE token_hash=?', [hash('sha256', $token)]) : null;
        abort_unless($server, 401, 'Token do agente inválido');
        abort_unless($server->active, 403, 'Servidor desativado no Monitorly');
        $data = $request->validate(ServerWatch::VALIDATION);

        return ['ok' => true, 'findings' => $watch->ingest($server, $data, $request->ip())];
    }

    /** Baixa o script do agente (para instalar com curl). */
    public function script()
    {
        return response()->file(resource_path('agent/monitorly-agent.php'), ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
