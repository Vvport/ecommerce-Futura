<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Painel de status do cliente: link secreto (sem login) por cliente. */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE clients ADD COLUMN status_token text UNIQUE;             -- NULL = link desligado
ALTER TABLE clients ADD COLUMN status_token_created_at timestamptz;
ALTER TABLE clients ADD COLUMN status_viewed_at timestamptz;          -- último acesso do cliente ao painel
SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE clients DROP COLUMN status_token, DROP COLUMN status_token_created_at, DROP COLUMN status_viewed_at');
    }
};
