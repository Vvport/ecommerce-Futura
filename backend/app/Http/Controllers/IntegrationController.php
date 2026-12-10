<?php

namespace App\Http\Controllers;

use App\ClientPanel\ClientPanel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * API para o e-commerce mostrar o painel do cliente dentro do admin da loja.
 * Chamada servidor-a-servidor (o backend do e-commerce chama, nunca o navegador),
 * com a chave ECOMMERCE_API_TOKEN no cabeçalho Authorization: Bearer.
 */
class IntegrationController
{
    public function clientPanel(Request $request)
    {
        $expected = (string) config('monitorly.ecommerce_api_token');
        abort_if($expected === '', 503, 'Integração com o e-commerce desligada (ECOMMERCE_API_TOKEN vazio)');
        abort_unless(hash_equals($expected, (string) $request->bearerToken()), 401, 'Chave inválida');

        $data = $request->validate([
            'client' => 'required_without:store|nullable|string|max:100',
            'store' => 'required_without:client|nullable|string|max:100',
        ]);
        $clientId = $request->filled('client')
            ? DB::table('clients')->where('external_id', $data['client'])->value('id')
            : DB::table('stores')->where('external_id', $data['store'])->value('client_id');
        abort_unless($clientId, 404, 'Cliente não encontrado no Monitorly');

        return response()->json(ClientPanel::build($clientId))->header('Cache-Control', 'no-store');
    }
}
