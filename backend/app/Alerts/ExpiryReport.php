<?php

namespace App\Alerts;

use App\Support\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Aviso de vencimento de SSL e domínio, só para a equipe (nunca para o cliente).
 *
 * Os vencimentos costumam cair no mesmo dia, então em vez de um alerta por loja
 * manda UMA mensagem (um e-mail + uma mensagem no Discord) com um PDF anexo
 * listando todos os clientes. Só envia quando alguma loja chega num marco novo
 * (30, 15, 7 dias ou vencido); cada marco é avisado uma vez só.
 */
class ExpiryReport
{
    public const TZ = 'America/Sao_Paulo';

    /** @return int[] marcos em dias, do maior para o menor (0 = vencido) */
    public static function milestones(): array
    {
        $m = array_filter(array_map('intval', explode(',', (string) config('monitorly.expiry_milestones'))), fn ($d) => $d > 0);
        rsort($m);

        return [...array_values(array_unique($m)), 0];
    }

    /** Marco atual para quem vence daqui a $days dias (null = ainda longe). */
    public static function milestoneFor(int $days): ?int
    {
        if ($days < 0) {
            return 0;
        }
        $hit = null;
        foreach (self::milestones() as $m) {
            if ($m > 0 && $days <= $m) {
                $hit = $m; // fica com o menor marco que já foi alcançado
            }
        }

        return $hit;
    }

    /**
     * Monta a lista de tudo que vence dentro do maior marco (ou já venceu).
     *
     * @return array{ssl: array, domain: array}
     */
    public function collect(): array
    {
        $max = max(self::milestones());
        $today = Carbon::now(self::TZ)->startOfDay();
        $out = ['ssl' => [], 'domain' => []];

        foreach (['ssl' => 'ssl_valid_to', 'domain' => 'domain_expires_at'] as $kind => $col) {
            $rows = DB::select(<<<SQL
                SELECT s.id AS store_id, s.name AS store_name, s.url, s.domain_name, s.ssl_issuer, s.ssl_error,
                       s.$col AS expires_at, c.external_id AS client_external_id, c.name AS client_name
                FROM stores s JOIN clients c ON c.id = s.client_id
                WHERE s.active AND s.$col IS NOT NULL
                ORDER BY s.$col, c.external_id, s.name
            SQL);
            foreach ($rows as $r) {
                $exp = Carbon::parse($r->expires_at)->tz(self::TZ);
                $days = (int) $today->diffInDays($exp->copy()->startOfDay(), false);
                $milestone = self::milestoneFor($days);
                if ($milestone === null || $days > $max) {
                    continue;
                }
                $r->expires_on = $exp->toDateString();
                $r->days = $days;
                $r->milestone = $milestone;
                $r->host = parse_url($r->url, PHP_URL_HOST) ?: $r->url;
                $r->is_new = false;
                $out[$kind][] = $r;
            }
        }

        // quais ainda não foram avisados neste marco
        foreach ($out as $kind => $list) {
            if (! $list) {
                continue;
            }
            $sent = DB::table('expiry_notices')->where('kind', $kind)->whereIn('store_id', array_map(fn ($r) => $r->store_id, $list))
                ->get(['store_id', 'expires_on', 'milestone'])
                ->map(fn ($n) => $n->store_id.'|'.substr($n->expires_on, 0, 10).'|'.$n->milestone)->flip();
            foreach ($list as $r) {
                $r->is_new = ! isset($sent[$r->store_id.'|'.$r->expires_on.'|'.$r->milestone]);
            }
        }

        return $out;
    }

    public static function countNew(array $data): int
    {
        return count(array_filter([...$data['ssl'], ...$data['domain']], fn ($r) => $r->is_new));
    }

    public function pdf(array $data): string
    {
        return Pdf::loadView('reports.expiry', [
            'ssl' => $data['ssl'],
            'domain' => $data['domain'],
            'generatedAt' => Carbon::now(self::TZ),
            'milestones' => array_filter(self::milestones()),
        ])->setPaper('a4')->output();
    }

    public static function summary(array $data): string
    {
        $parts = [];
        foreach (['ssl' => 'certificado(s) SSL', 'domain' => 'domínio(s)'] as $kind => $label) {
            $list = $data[$kind];
            if (! $list) {
                continue;
            }
            $expired = count(array_filter($list, fn ($r) => $r->days < 0));
            $soonest = min(array_map(fn ($r) => $r->days, $list));
            $txt = count($list)." $label vencendo em até ".max(self::milestones()).' dias';
            if ($expired) {
                $txt .= " ($expired já vencido(s))";
            } else {
                $txt .= " (o mais próximo em $soonest dia(s))";
            }
            $parts[] = $txt;
        }

        return implode("\n", $parts);
    }

    /**
     * Roda a verificação. Envia só se houver marco novo (ou $force).
     *
     * @return array{sent: bool, new: int, ssl: int, domain: int, error: ?string}
     */
    public function run(bool $force = false, bool $dryRun = false): array
    {
        $data = $this->collect();
        $new = self::countNew($data);
        $result = ['sent' => false, 'new' => $new, 'ssl' => count($data['ssl']), 'domain' => count($data['domain']), 'error' => null];
        if ($dryRun || (! $new && ! $force) || (! $data['ssl'] && ! $data['domain'])) {
            return $result;
        }

        $email = AlertDispatcher::emailConfigured();
        $discord = AlertDispatcher::discordConfigured() && in_array('ssl_expiring', Settings::get('discordTypes'), true);
        if (! $email && ! $discord) {
            $result['error'] = 'Nenhum canal configurado (MAIL_HOST e/ou DISCORD_WEBHOOK_URL)';
            Log::warning('aviso de vencimento não enviado: '.$result['error']);

            return $result;
        }

        $pdf = $this->pdf($data);
        $filename = 'vencimentos-ssl-'.Carbon::now(self::TZ)->format('Y-m-d').'.pdf';
        $title = '🔒 Vencimentos de SSL e domínio: '.(count($data['ssl']) + count($data['domain'])).' loja(s)';
        $text = self::summary($data)."\nLista completa com o ID de cada cliente no PDF anexo.";

        $errors = [];
        $emailDone = $discordDone = false;
        if ($discord) {
            try {
                $this->sendDiscord($title, $text, $pdf, $filename);
                $discordDone = true;
            } catch (\Throwable $e) {
                $errors[] = 'Discord: '.$e->getMessage();
            }
        }
        if ($email) {
            try {
                $emailDone = $this->sendEmail($title, $text, $pdf, $filename);
            } catch (\Throwable $e) {
                $errors[] = 'E-mail: '.$e->getMessage();
            }
        }

        $error = $errors ? mb_substr(implode(' | ', $errors), 0, 1000) : null;
        $reportId = DB::table('expiry_reports')->insertGetId([
            'ssl_count' => count($data['ssl']), 'domain_count' => count($data['domain']),
            'email_done' => $emailDone, 'discord_done' => $discordDone, 'error' => $error,
        ]);

        // só marca como avisado se pelo menos um canal recebeu (senão tenta de novo na próxima rodada)
        if ($emailDone || $discordDone) {
            $now = now();
            $rows = [];
            foreach ($data as $kind => $list) {
                foreach ($list as $r) {
                    $rows[] = ['kind' => $kind, 'store_id' => $r->store_id, 'expires_on' => $r->expires_on, 'milestone' => $r->milestone, 'report_id' => $reportId, 'created_at' => $now];
                }
            }
            DB::table('expiry_notices')->insertOrIgnore($rows);
            $result['sent'] = true;
            Log::info('aviso de vencimento enviado', ['ssl' => count($data['ssl']), 'domain' => count($data['domain'])]);
        }
        if ($error) {
            Log::error('falha no aviso de vencimento', ['error' => $error]);
        }
        $result['error'] = $error;

        return $result;
    }

    /** Uma mensagem no Discord com o PDF anexado. */
    private function sendDiscord(string $title, string $text, string $pdf, string $filename): void
    {
        $payload = [
            'username' => 'Monitorly',
            'embeds' => [[
                'title' => mb_substr($title, 0, 250),
                'description' => mb_substr($text, 0, 3500),
                'url' => config('monitorly.public_url').'/lojas',
                'color' => 0xEAB308,
                'footer' => ['text' => Settings::ALERT_TYPES['ssl_expiring']],
                'timestamp' => now()->toIso8601String(),
            ]],
        ];
        $res = Http::timeout(30)
            ->attach('files[0]', $pdf, $filename, ['Content-Type' => 'application/pdf'])
            ->post(config('monitorly.discord_webhook_url'), ['payload_json' => json_encode($payload)]);
        if (! $res->successful()) {
            throw new \RuntimeException('Discord respondeu '.$res->status().': '.mb_substr($res->body(), 0, 200));
        }
    }

    /** Um e-mail só, para todos os inscritos em "SSL próximo do vencimento" (em cópia oculta). */
    private function sendEmail(string $title, string $text, string $pdf, string $filename): bool
    {
        $to = DB::table('alert_subscriptions as a')->join('users as u', 'u.id', '=', 'a.user_id')
            ->where('u.active', true)->where('a.type', 'ssl_expiring')->distinct()->orderBy('u.email')->pluck('u.email')->all();
        if (! $to) {
            return false;
        }
        $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#0f172a">'
            .'<h2 style="margin:0 0 8px">'.e($title).'</h2>'
            .'<p>'.nl2br(e($text)).'</p>'
            .'<p style="color:#64748b;font-size:12px">Aviso interno do Monitorly para suporte e programadores. Não encaminhar ao cliente.</p></div>';
        Mail::html($html, function ($m) use ($to, $title, $pdf, $filename) {
            $m->to(config('mail.from.address'))->bcc($to)->subject("[Monitorly] $title")
                ->attachData($pdf, $filename, ['mime' => 'application/pdf']);
        });

        return true;
    }
}
