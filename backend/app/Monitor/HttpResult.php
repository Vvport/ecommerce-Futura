<?php

namespace App\Monitor;

class HttpResult
{
    public function __construct(
        public bool $ok,               // recebeu resposta HTTP (qualquer código)
        public ?int $httpCode,
        public ?int $responseMs,
        public string $finalUrl,
        public array $redirects = [],
        public ?string $errorType = null,
        public ?string $errorMessage = null,
        public string $body = '',              // HTML da página (até 2 MB), usado para detectar mudanças
        public ?string $contentType = null,
    ) {
    }

    public function isFailure(): bool
    {
        return ! $this->ok || $this->errorType === 'http_5xx';
    }
}
