<?php

namespace App\Http\Controllers;

use App\Monitor\Classifier;
use App\PageSpeed\PageSpeed;
use App\Support\Audit;
use App\Support\Fmt;
use App\Support\Stats;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReportController
{
    private function filters(Request $request): array
    {
        $f = $request->validate([
            'clientId' => 'nullable|integer',
            'storeId' => 'nullable|integer',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'type' => 'nullable|string|max:50',
        ]);
        $to = isset($f['to']) ? CarbonImmutable::parse($f['to']) : CarbonImmutable::now();
        // data sem horário (aaaa-mm-dd) vai até o fim do dia
        if (isset($f['to']) && strlen($f['to']) === 10) {
            $to = $to->endOfDay();
        }
        $from = isset($f['from']) ? CarbonImmutable::parse($f['from']) : $to->subDays(30);
        abort_if($from > $to, 400, 'Data inicial maior que a final');

        return ['from' => $from, 'to' => $to, 'clientId' => $f['clientId'] ?? null, 'storeId' => $f['storeId'] ?? null, 'type' => $f['type'] ?? null];
    }

    public static function build(array $f): array
    {
        $from = $f['from']->toIso8601String();
        $to = $f['to']->toIso8601String();
        $stats = Stats::stores($from, $to, $f['clientId'], $f['storeId']);
        $incidents = DB::select(<<<'SQL'
            SELECT i.*, s.name AS store_name, c.name AS client_name,
              COALESCE(i.duration_seconds, EXTRACT(EPOCH FROM now() - i.started_at)::int) AS current_duration
            FROM incidents i JOIN stores s ON s.id=i.store_id JOIN clients c ON c.id=i.client_id
            WHERE i.started_at BETWEEN ? AND ? AND (?::int IS NULL OR i.client_id=?) AND (?::int IS NULL OR i.store_id=?)
              AND (?::text IS NULL OR i.type=? OR (?='offline' AND i.severity='critical'))
            ORDER BY i.started_at DESC LIMIT 1000
        SQL, [$from, $to, $f['clientId'], $f['clientId'], $f['storeId'], $f['storeId'], $f['type'], $f['type'], $f['type']]);

        $t = ['checks' => 0, 'offline' => 0, 'incidents' => 0, 'downtime' => 0, 'max' => 0, 'avgSum' => 0, 'avgN' => 0];
        foreach ($stats as $s) {
            $t['checks'] += $s->total_checks;
            $t['offline'] += $s->offline_checks;
            $t['incidents'] += $s->incidents;
            $t['downtime'] += $s->downtime_seconds;
            if ($s->max_ms !== null) {
                $t['max'] = max($t['max'], $s->max_ms);
            }
            if ($s->avg_ms !== null) {
                $n = $s->total_checks - $s->offline_checks;
                $t['avgSum'] += $s->avg_ms * $n;
                $t['avgN'] += $n;
            }
        }

        return [
            'from' => $from,
            'to' => $to,
            'stores' => $stats,
            'incidents' => $incidents,
            'totals' => [
                'checks' => $t['checks'],
                'uptime_pct' => $t['checks'] ? round(100 * ($t['checks'] - $t['offline']) / $t['checks'], 2) : null,
                'avg_ms' => $t['avgN'] ? (int) round($t['avgSum'] / $t['avgN']) : null,
                'max_ms' => $t['max'] ?: null,
                'incidents' => $t['incidents'],
                'downtime_seconds' => $t['downtime'],
            ],
        ];
    }

    public function summary(Request $request)
    {
        return self::build($this->filters($request));
    }

    public function series(Request $request)
    {
        $r = Fmt::range($request->query('range'));

        return Stats::series($r['hours'], $r['bucket'], $request->integer('storeId') ?: null, $request->integer('clientId') ?: null);
    }

    /** Relatório individual do cliente em PDF. */
    public function pdf(Request $request, int $id)
    {
        $client = DB::selectOne('SELECT * FROM clients WHERE id=?', [$id]) ?? abort(404, 'Cliente não encontrado');
        $f = $this->filters($request);
        $f['clientId'] = $id;
        $report = self::build($f);
        Audit::log('gerou_relatorio_pdf', 'client', $id, ['from' => $report['from'], 'to' => $report['to']]);

        $pdf = Pdf::loadView('reports.client', [
            'client' => $client,
            'r' => $report,
            'by' => $request->user()->name,
            'labels' => Classifier::LABELS + ['ssl_expiring' => 'SSL perto de vencer'],
            'statusPt' => IncidentController::STATUS,
            'speed' => PageSpeed::latestScores(array_map(fn ($s) => $s->store_id, $report['stores'])),
        ])->setPaper('a4');

        return $pdf->download('relatorio-'.Str::slug($client->name).'.pdf');
    }
}
