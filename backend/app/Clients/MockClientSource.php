<?php

namespace App\Clients;

class MockClientSource implements ClientSource
{
    public function name(): string
    {
        return 'dados fictícios (database/seed/clients.json)';
    }

    public function fetchClients(): array
    {
        return json_decode(file_get_contents(database_path('seed/clients.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
