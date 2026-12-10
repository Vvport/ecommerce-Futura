<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Aviso de vencimento (SSL e domínio) para a equipe.
 * Guarda quais marcos (30, 15, 7 dias, vencido) já foram avisados, para nunca repetir.
 * Se o certificado for renovado a data muda e os marcos começam do zero.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE expiry_notices (
  id          bigserial PRIMARY KEY,
  kind        text NOT NULL CHECK (kind IN ('ssl', 'domain')),
  store_id    integer NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
  expires_on  date NOT NULL,
  milestone   integer NOT NULL,              -- 30, 15, 7 ou 0 (vencido)
  report_id   bigint,
  created_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (kind, store_id, expires_on, milestone)
);

-- Um envio = uma mensagem (e-mail + Discord) com um PDF
CREATE TABLE expiry_reports (
  id            bigserial PRIMARY KEY,
  created_at    timestamptz NOT NULL DEFAULT now(),
  ssl_count     integer NOT NULL,
  domain_count  integer NOT NULL,
  email_done    boolean NOT NULL DEFAULT false,
  discord_done  boolean NOT NULL DEFAULT false,
  error         text
);
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS expiry_notices; DROP TABLE IF EXISTS expiry_reports;');
    }
};
