<?php

// Mensagens de validação em português (só as regras usadas no Monitorly)
return [
    'array' => 'O campo :attribute precisa ser uma lista.',
    'boolean' => 'O campo :attribute precisa ser verdadeiro ou falso.',
    'date' => 'O campo :attribute não é uma data válida.',
    'email' => 'O campo :attribute precisa ser um e-mail válido.',
    'exists' => 'O :attribute escolhido não existe.',
    'in' => 'O valor de :attribute não é permitido.',
    'integer' => 'O campo :attribute precisa ser um número inteiro.',
    'max' => ['numeric' => 'O campo :attribute não pode ser maior que :max.', 'string' => 'O campo :attribute não pode ter mais de :max caracteres.', 'array' => 'O campo :attribute não pode ter mais de :max itens.'],
    'min' => ['numeric' => 'O campo :attribute precisa ser pelo menos :min.', 'string' => 'O campo :attribute precisa ter pelo menos :min caracteres.', 'array' => 'O campo :attribute precisa ter pelo menos :min itens.'],
    'present' => 'O campo :attribute é obrigatório.',
    'required' => 'O campo :attribute é obrigatório.',
    'string' => 'O campo :attribute precisa ser um texto.',
    'unique' => 'Já existe um cadastro com este :attribute.',

    'attributes' => [
        'name' => 'nome', 'email' => 'e-mail', 'password' => 'senha', 'role' => 'perfil', 'active' => 'ativo',
        'alerts' => 'alertas', 'url' => 'URL', 'client_id' => 'cliente', 'interval_minutes' => 'intervalo',
        'timeout_ms' => 'timeout', 'slow_threshold_ms' => 'limite de lentidão', 'notes' => 'observações',
        'status' => 'status', 'assigned_to' => 'responsável', 'message' => 'comentário', 'current' => 'senha atual',
        'next' => 'nova senha', 'from' => 'data inicial', 'to' => 'data final', 'channel' => 'canal',
        'retries' => 'tentativas', 'retryDelaySeconds' => 'espera entre tentativas', 'alertCooldownMinutes' => 'agrupamento de alertas',
        'sslWarningDays' => 'aviso de SSL', 'domainWarningDays' => 'aviso de domínio', 'recurringThreshold' => 'falhas recorrentes',
    ],
];
