<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Servidores vigiados por agente (DDoS, força bruta, varredura, sobrecarga). */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE servers (
  id              serial PRIMARY KEY,
  name            text NOT NULL,
  token_hash      text NOT NULL UNIQUE,         -- sha256 do token do agente (o token em si não fica guardado)
  active          boolean NOT NULL DEFAULT true,
  status          text NOT NULL DEFAULT 'unknown' CHECK (status IN ('unknown', 'ok', 'warning', 'attack', 'silent')),
  status_reason   text,
  hostname        text,
  agent_version   text,
  last_ip         text,
  last_report_at  timestamptz,
  created_at      timestamptz NOT NULL DEFAULT now()
);

-- Um resumo por rodada do agente (normalmente 1 por minuto)
CREATE TABLE server_reports (
  id             bigserial PRIMARY KEY,
  server_id      integer NOT NULL REFERENCES servers(id) ON DELETE CASCADE,
  received_at    timestamptz NOT NULL DEFAULT now(),
  window_seconds integer NOT NULL,
  requests       integer NOT NULL,
  rpm            integer NOT NULL,              -- acessos por minuto
  unique_ips     integer NOT NULL,
  s2xx integer NOT NULL DEFAULT 0, s3xx integer NOT NULL DEFAULT 0, s4xx integer NOT NULL DEFAULT 0, s5xx integer NOT NULL DEFAULT 0,
  login_posts    integer NOT NULL DEFAULT 0,
  scans          integer NOT NULL DEFAULT 0,
  load1 real, cpus integer, mem_used_pct real, disk_used_pct real, connections integer, syn_recv integer,
  top_ips        jsonb, login_top jsonb, scan_top jsonb, scan_examples jsonb, log_errors jsonb
);
CREATE INDEX server_reports_time ON server_reports (server_id, received_at DESC);

-- Problema detectado (ataque, sobrecarga, agente parado). Um aberto por tipo por servidor.
CREATE TABLE server_findings (
  id           serial PRIMARY KEY,
  server_id    integer NOT NULL REFERENCES servers(id) ON DELETE CASCADE,
  kind         text NOT NULL,
  level        text NOT NULL CHECK (level IN ('warning', 'critical')),
  message      text NOT NULL,
  details      jsonb,
  started_at   timestamptz NOT NULL DEFAULT now(),
  last_seen_at timestamptz NOT NULL DEFAULT now(),
  ended_at     timestamptz,
  seen_count   integer NOT NULL DEFAULT 1
);
CREATE UNIQUE INDEX server_findings_one_open ON server_findings (server_id, kind) WHERE ended_at IS NULL;
CREATE INDEX server_findings_time ON server_findings (server_id, started_at DESC);

ALTER TABLE alerts ADD COLUMN server_id integer REFERENCES servers(id) ON DELETE CASCADE;

INSERT INTO alert_subscriptions (user_id, type)
  SELECT user_id, 'server_attack' FROM alert_subscriptions WHERE type = 'critical_incident'
  ON CONFLICT DO NOTHING;
UPDATE settings SET value = jsonb_set(value, '{discordTypes}', (value->'discordTypes') || '"server_attack"')
  WHERE key = 'main' AND value ? 'discordTypes' AND NOT (value->'discordTypes') ? 'server_attack';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE alerts DROP COLUMN IF EXISTS server_id;
DROP TABLE IF EXISTS server_findings, server_reports, servers;
DELETE FROM alert_subscriptions WHERE type = 'server_attack';
SQL);
    }
};
