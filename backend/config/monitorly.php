<?php

return [
    // Primeiro administrador (criado só quando não existe nenhum usuário)
    'admin' => [
        'name' => env('ADMIN_NAME', 'Administrador'),
        'email' => env('ADMIN_EMAIL', 'admin@futurasistemas.com.br'),
        'password' => env('ADMIN_PASSWORD', 'admin123'),
    ],

    // Fonte de clientes: "mock" (dados fictícios) ou "http" (API do sistema interno)
    'client_source' => env('CLIENT_SOURCE', 'mock'),
    'client_source_url' => env('CLIENT_SOURCE_URL'),
    'client_source_token' => env('CLIENT_SOURCE_TOKEN'),
    'client_sync_minutes' => (int) env('CLIENT_SYNC_MINUTES', 30),
    'demo_history' => (bool) env('DEMO_HISTORY', false),

    // Monitoramento
    'check_retention_days' => (int) env('CHECK_RETENTION_DAYS', 90),
    // NUNCA ligar sem necessidade: libera acesso a IPs internos (desliga a proteção contra SSRF)
    'allow_private_targets' => (bool) env('ALLOW_PRIVATE_TARGETS', false),

    // Nota de velocidade (Google PageSpeed Insights). Sem chave o Google bloqueia quase tudo.
    // Chave grátis: https://developers.google.com/speed/docs/insights/v5/get-started
    'pagespeed_api_key' => env('PAGESPEED_API_KEY'),
    'pagespeed_time' => env('PAGESPEED_TIME', '04:00'),          // horário da análise diária (fuso do servidor)
    'pagespeed_retention_days' => (int) env('PAGESPEED_RETENTION_DAYS', 365),

    // Chave que o e-commerce usa para buscar o painel do cliente (vazio = integração desligada)
    // Gerar: openssl rand -hex 32
    'ecommerce_api_token' => env('ECOMMERCE_API_TOKEN'),

    // Replicação (e-commerce <-> ERP), mostrada no painel do cliente.
    // "mock" (dados fictícios) ou "http" (URL da replicação). Veja o README.
    'replication_source' => env('REPLICATION_SOURCE', 'mock'),
    'replication_source_url' => env('REPLICATION_SOURCE_URL'),
    'replication_source_token' => env('REPLICATION_SOURCE_TOKEN'),
    // Sem "status" na resposta: até X minutos sem sincronizar = ok; até Y = atrasado; mais que Y = parado
    'replication_late_minutes' => (int) env('REPLICATION_LATE_MINUTES', 15),
    'replication_stopped_minutes' => (int) env('REPLICATION_STOPPED_MINUTES', 60),

    // Aviso de vencimento de SSL e domínio (para a equipe): uma mensagem por dia com PDF, só nos marcos
    'expiry_report_time' => env('EXPIRY_REPORT_TIME', '08:00'),     // horário de Brasília
    'expiry_milestones' => env('EXPIRY_MILESTONES', '30,15,7'),     // dias antes; vencido sempre avisa

    // Alertas
    'discord_webhook_url' => env('DISCORD_WEBHOOK_URL'),
    'public_url' => rtrim(env('PUBLIC_URL', 'http://localhost:8080'), '/'),
];
