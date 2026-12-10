<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Alerta de mudança estranha na página (possível invasão ou erro de deploy). */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- Liga/desliga por loja (útil para páginas que mudam demais sozinhas)
ALTER TABLE stores ADD COLUMN content_watch boolean NOT NULL DEFAULT true;

-- "Retrato" aceito da página inicial: texto normalizado, título e domínios externos conhecidos
CREATE TABLE page_baselines (
  store_id    integer PRIMARY KEY REFERENCES stores(id) ON DELETE CASCADE,
  fingerprint jsonb NOT NULL,
  captured_at timestamptz NOT NULL DEFAULT now(),
  updated_at  timestamptz,
  accepted_by bigint REFERENCES users(id) ON DELETE SET NULL
);

-- Cada mudança estranha detectada. Fica "aberta" até alguém aceitar (ou a página voltar ao normal).
CREATE TABLE content_changes (
  id             serial PRIMARY KEY,
  store_id       integer NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
  client_id      integer NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
  status         text NOT NULL DEFAULT 'aberta' CHECK (status IN ('aberta', 'aceita', 'normalizada')),
  suspicious     boolean NOT NULL DEFAULT false,   -- domínio externo novo = possível invasão
  reasons        jsonb NOT NULL,
  new_domains    jsonb NOT NULL DEFAULT '[]',
  change_percent integer,
  before         jsonb,
  after          jsonb,
  detected_at    timestamptz NOT NULL DEFAULT now(),
  last_seen_at   timestamptz NOT NULL DEFAULT now(),
  seen_count     integer NOT NULL DEFAULT 1,
  resolved_at    timestamptz,
  resolved_by    bigint REFERENCES users(id) ON DELETE SET NULL
);
CREATE UNIQUE INDEX content_changes_one_open ON content_changes (store_id) WHERE status = 'aberta';
CREATE INDEX content_changes_store ON content_changes (store_id, detected_at DESC);

-- Quem já recebia incidente crítico por e-mail passa a receber este alerta também
INSERT INTO alert_subscriptions (user_id, type)
  SELECT user_id, 'content_change' FROM alert_subscriptions WHERE type = 'critical_incident'
  ON CONFLICT DO NOTHING;

-- Liga o Discord para este alerta em quem já salvou as configurações
UPDATE settings SET value = jsonb_set(value, '{discordTypes}', (value->'discordTypes') || '"content_change"')
  WHERE key = 'main' AND value ? 'discordTypes' AND NOT (value->'discordTypes') ? 'content_change';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS content_changes, page_baselines;
ALTER TABLE stores DROP COLUMN IF EXISTS content_watch;
DELETE FROM alert_subscriptions WHERE type = 'content_change';
SQL);
    }
};
