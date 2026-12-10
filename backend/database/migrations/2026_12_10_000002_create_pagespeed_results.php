<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Nota de velocidade (Google PageSpeed Insights): uma linha por análise, celular ou computador. */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE pagespeed_results (
  id           bigserial PRIMARY KEY,
  store_id     integer NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
  strategy     text NOT NULL CHECK (strategy IN ('mobile', 'desktop')),
  checked_at   timestamptz NOT NULL DEFAULT now(),
  score        integer CHECK (score BETWEEN 0 AND 100),
  metrics      jsonb,   -- tempos do laboratório (LCP, FCP, TBT, CLS, Speed Index)
  field        jsonb,   -- dados reais de visitantes (Chrome UX Report), quando o Google tem
  suggestions  jsonb,   -- o que melhorar, do mais importante para o menos
  error        text
);
CREATE INDEX pagespeed_store_time ON pagespeed_results (store_id, strategy, checked_at DESC);
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS pagespeed_results');
    }
};
