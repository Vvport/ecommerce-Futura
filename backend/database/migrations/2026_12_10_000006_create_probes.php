<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Teste de outros lugares: sondas instaladas em outras cidades/redes checam as lojas
 * e só se marca Offline quando a maioria dos locais concorda.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE probes (
  id            serial PRIMARY KEY,
  name          text NOT NULL,
  city          text,
  token_hash    text NOT NULL UNIQUE,            -- sha256 do token (o token em si não fica guardado)
  active        boolean NOT NULL DEFAULT true,
  status        text NOT NULL DEFAULT 'unknown' CHECK (status IN ('unknown', 'ok', 'silent')),
  version       text,
  last_ip       text,
  last_seen_at  timestamptz,
  created_at    timestamptz NOT NULL DEFAULT now()
);

-- Resultado de cada verificação feita por uma sonda
CREATE TABLE probe_checks (
  id            bigserial PRIMARY KEY,
  probe_id      integer NOT NULL REFERENCES probes(id) ON DELETE CASCADE,
  store_id      integer NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
  checked_at    timestamptz NOT NULL DEFAULT now(),
  purpose       text NOT NULL CHECK (purpose IN ('routine', 'confirm')),
  status        text NOT NULL CHECK (status IN ('online', 'unstable', 'offline')),
  http_code     integer,
  response_ms   integer,
  error_type    text,
  error_message text
);
CREATE INDEX probe_checks_last ON probe_checks (probe_id, store_id, checked_at DESC);
CREATE INDEX probe_checks_store ON probe_checks (store_id, checked_at DESC);
CREATE INDEX probe_checks_time ON probe_checks (checked_at);

-- Loja esperando a confirmação das sondas (o servidor principal viu a loja fora do ar)
ALTER TABLE stores ADD COLUMN confirm_requested_at timestamptz, ADD COLUMN confirm_payload jsonb;
-- Votos de cada local na verificação e se o servidor principal foi vencido pela maioria
ALTER TABLE checks ADD COLUMN votes jsonb, ADD COLUMN main_overruled boolean NOT NULL DEFAULT false;

INSERT INTO alert_subscriptions (user_id, type)
  SELECT user_id, 'probe_problem' FROM alert_subscriptions WHERE type = 'critical_incident'
  ON CONFLICT DO NOTHING;
UPDATE settings SET value = jsonb_set(value, '{discordTypes}', (value->'discordTypes') || '"probe_problem"')
  WHERE key = 'main' AND value ? 'discordTypes' AND NOT (value->'discordTypes') ? 'probe_problem';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE checks DROP COLUMN IF EXISTS votes, DROP COLUMN IF EXISTS main_overruled;
ALTER TABLE stores DROP COLUMN IF EXISTS confirm_requested_at, DROP COLUMN IF EXISTS confirm_payload;
DROP TABLE IF EXISTS probe_checks, probes;
DELETE FROM alert_subscriptions WHERE type = 'probe_problem';
SQL);
    }
};
