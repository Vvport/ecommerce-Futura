<?php
/**
 * EXEMPLO para o backend do e-commerce (PHP 7.4+).
 *
 * Rota do admin da loja que busca o painel no Monitorly e devolve o JSON para o navegador.
 * A chave do Monitorly fica SÓ aqui no servidor, nunca no navegador.
 *
 * Adapte ao framework do e-commerce:
 *  - confira que quem chama está logado no admin da loja;
 *  - troque pegarIdDoClienteLogado() pelo jeito que o e-commerce sabe qual é o cliente
 *    (o mesmo ID de cadastro que o sistema interno manda para o Monitorly como "externalId").
 */

const MONITORLY_URL = 'https://monitorly.futurasistemas.com.br'; // PUBLIC_URL do Monitorly
const MONITORLY_KEY = 'cole-aqui-o-ECOMMERCE_API_TOKEN';         // melhor ler de variável de ambiente

function painelDoCliente(string $clientId): array
{
    $url = MONITORLY_URL.'/api/integration/client-panel?client='.rawurlencode($clientId);
    // ou ?store=ID-da-loja, se for mais fácil identificar pela loja

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer '.MONITORLY_KEY],
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    if ($body === false || $code !== 200) {
        return ['erro' => 'Painel indisponível no momento'];
    }

    return json_decode($body, true);
}

// ---- Exemplo de uso numa rota do admin: GET /admin/painel-status
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(painelDoCliente(pegarIdDoClienteLogado()));

// Para usar no Twig em vez de Vue: passe painelDoCliente(...) para o template
// e monte a tela com os mesmos campos (veja o README desta pasta).
