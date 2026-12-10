<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Estrutura do Monitorly (PostgreSQL).
 * Escrita em SQL porque usa recursos do Postgres (índices parciais, CHECK, jsonb).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('admin', 'support'));

-- Clientes vêm do sistema interno (sincronização). external_id = ID do cadastro lá.
CREATE TABLE clients (
  id            serial PRIMARY KEY,
  external_id   text NOT NULL UNIQUE,
  internal_code text,
  name          text NOT NULL,
  email         text,
  phone         text,
  status        text NOT NULL DEFAULT 'ativo',
  notes         text,
  synced_at     timestamptz,
  created_at    timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE stores (
  id                  serial PRIMARY KEY,
  client_id           integer NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
  external_id         text UNIQUE,
  source              text NOT NULL DEFAULT 'sync' CHECK (source IN ('sync', 'manual')),
  name                text NOT NULL,
  url                 text NOT NULL,
  active              boolean NOT NULL DEFAULT true,
  interval_minutes    integer NOT NULL DEFAULT 5 CHECK (interval_minutes IN (1, 3, 5, 10)),
  timeout_ms          integer NOT NULL DEFAULT 15000,
  slow_threshold_ms   integer NOT NULL DEFAULT 3000,
  status              text NOT NULL DEFAULT 'unknown' CHECK (status IN ('unknown', 'online', 'unstable', 'offline')),
  status_reason       text,
  status_changed_at   timestamptz,
  last_check_at       timestamptz,
  last_response_ms    integer,
  last_http_code      integer,
  next_check_at       timestamptz NOT NULL DEFAULT now(),
  ssl_valid_from      timestamptz,
  ssl_valid_to        timestamptz,
  ssl_issuer          text,
  ssl_subject         text,
  ssl_error           text,
  ssl_checked_at      timestamptz,
  domain_name         text,
  domain_expires_at   timestamptz,
  domain_registrar    text,
  domain_status       text,
  domain_checked_at   timestamptz,
  created_at          timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX stores_next_check ON stores (next_check_at) WHERE active;

-- Uma linha por verificação (histórico / logs)
CREATE TABLE checks (
  id            bigserial PRIMARY KEY,
  store_id      integer NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
  checked_at    timestamptz NOT NULL DEFAULT now(),
  status        text NOT NULL CHECK (status IN ('online', 'unstable', 'offline')),
  http_code     integer,
  response_ms   integer,
  error_type    text,
  error_message text,
  final_url     text,
  attempts      integer NOT NULL DEFAULT 1
);
CREATE INDEX checks_store_time ON checks (store_id, checked_at DESC);
CREATE INDEX checks_time ON checks (checked_at);

CREATE TABLE incidents (
  id               serial PRIMARY KEY,
  store_id         integer NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
  client_id        integer NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
  type             text NOT NULL,
  severity         text NOT NULL CHECK (severity IN ('warning', 'critical')),
  status           text NOT NULL DEFAULT 'aberto' CHECK (status IN ('aberto', 'em_atendimento', 'aguardando_terceiros', 'resolvido')),
  title            text NOT NULL,
  http_code        integer,
  response_ms      integer,
  started_at       timestamptz NOT NULL DEFAULT now(),
  last_seen_at     timestamptz NOT NULL DEFAULT now(),
  recovered_at     timestamptz,
  resolved_at      timestamptz,
  duration_seconds integer,
  failure_count    integer NOT NULL DEFAULT 1,
  assigned_to      bigint REFERENCES users(id) ON DELETE SET NULL
);
-- No máximo um incidente "em andamento" (sem recuperação) por loja
CREATE UNIQUE INDEX incidents_one_open ON incidents (store_id) WHERE recovered_at IS NULL;
CREATE INDEX incidents_started ON incidents (started_at DESC);

CREATE TABLE incident_updates (
  id          serial PRIMARY KEY,
  incident_id integer NOT NULL REFERENCES incidents(id) ON DELETE CASCADE,
  user_id     bigint REFERENCES users(id) ON DELETE SET NULL,
  kind        text NOT NULL CHECK (kind IN ('system', 'comment', 'status')),
  message     text NOT NULL,
  created_at  timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX incident_updates_incident ON incident_updates (incident_id, created_at);

-- Feed de atividades recentes
CREATE TABLE events (
  id         bigserial PRIMARY KEY,
  store_id   integer REFERENCES stores(id) ON DELETE CASCADE,
  client_id  integer REFERENCES clients(id) ON DELETE CASCADE,
  type       text NOT NULL,
  level      text NOT NULL CHECK (level IN ('info', 'success', 'warning', 'critical')),
  message    text NOT NULL,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX events_time ON events (created_at DESC);

-- Fila de alertas (enviados pelo worker por e-mail e Discord)
CREATE TABLE alerts (
  id           bigserial PRIMARY KEY,
  type         text NOT NULL,
  store_id     integer REFERENCES stores(id) ON DELETE CASCADE,
  incident_id  integer REFERENCES incidents(id) ON DELETE SET NULL,
  dedupe_key   text,
  title        text NOT NULL,
  message      text NOT NULL,
  level        text NOT NULL,
  status       text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'sent', 'failed', 'skipped')),
  attempts     integer NOT NULL DEFAULT 0,
  discord_done boolean NOT NULL DEFAULT false,
  email_done   boolean NOT NULL DEFAULT false,
  last_error   text,
  created_at   timestamptz NOT NULL DEFAULT now(),
  sent_at      timestamptz
);
CREATE INDEX alerts_pending ON alerts (created_at) WHERE status = 'pending';
CREATE INDEX alerts_dedupe ON alerts (dedupe_key, created_at DESC);

-- Quais funcionários recebem cada tipo de alerta por e-mail
CREATE TABLE alert_subscriptions (
  user_id bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  type    text NOT NULL,
  PRIMARY KEY (user_id, type)
);

CREATE TABLE settings (
  key   text PRIMARY KEY,
  value jsonb NOT NULL
);

CREATE TABLE audit_log (
  id         bigserial PRIMARY KEY,
  user_id    bigint REFERENCES users(id) ON DELETE SET NULL,
  action     text NOT NULL,
  entity     text,
  entity_id  text,
  details    jsonb,
  ip         text,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX audit_time ON audit_log (created_at DESC);
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS audit_log, settings, alert_subscriptions, alerts, events, incident_updates, incidents, checks, stores, clients CASCADE');
    }
};
