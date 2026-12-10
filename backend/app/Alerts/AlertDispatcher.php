<?php

namespace App\Alerts;

use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Envia os alertas pendentes, agrupando vários numa mensagem só. */
class AlertDispatcher
{
    private const COLORS = ['critical' => 0xEF4444, 'warning' => 0xEAB308, 'success' => 0x22C55E, 'info' => 0x3B82F6];
    private const MAX_ATTEMPTS = 5;

    public static function emailConfigured(): bool
    {
        return config('mail.default') === 'smtp' && filled(config('mail.mailers.smtp.host')) && config('mail.mailers.smtp.host') !== '127.0.0.1';
    }

    public static function discordConfigured(): bool
    {
        return filled(config('monitorly.discord_webhook_url'));
    }

    public static function link(object $a): string
    {
        $base = config('monitorly.public_url');
        if ($a->incident_id) {
            return "$base/incidentes/{$a->incident_id}";
        }

        if (! empty($a->server_id)) {
            return "$base/servidores/{$a->server_id}";
        }

        return $a->store_id ? "$base/lojas/{$a->store_id}" : $base;
    }

    public function dispatchPending(): int
    {
        $pending = DB::select(<<<'SQL'
            UPDATE alerts SET attempts = attempts + 1
            WHERE id IN (SELECT id FROM alerts WHERE status='pending' ORDER BY created_at LIMIT 50 FOR UPDATE SKIP LOCKED)
            RETURNING id, type, title, message, level, store_id, incident_id, server_id, attempts, discord_done, email_done
        SQL);
        if (! $pending) {
            return 0;
        }
        $ids = '{'.implode(',', array_map(fn ($p) => $p->id, $pending)).'}';

        if (! self::emailConfigured() && ! self::discordConfigured()) {
            DB::update("UPDATE alerts SET status='skipped', last_error='Nenhum canal configurado (SMTP/Discord)' WHERE id = ANY(?::bigint[])", [$ids]);
            Log::warning('alertas ignorados: configure MAIL_HOST e/ou DISCORD_WEBHOOK_URL', ['count' => count($pending)]);

            return 0;
        }

        // cada canal é marcado separadamente, para não repetir no Discord se só o e-mail falhou
        $errors = [];
        $discordTypes = Settings::get('discordTypes');
        try {
            $this->sendDiscord(array_values(array_filter($pending, fn ($p) => ! $p->discord_done && in_array($p->type, $discordTypes, true))));
            DB::update('UPDATE alerts SET discord_done=true WHERE id = ANY(?::bigint[])', [$ids]);
        } catch (\Throwable $e) {
            $errors[] = 'Discord: '.$e->getMessage();
        }
        try {
            $this->sendEmails(array_values(array_filter($pending, fn ($p) => ! $p->email_done)));
            DB::update('UPDATE alerts SET email_done=true WHERE id = ANY(?::bigint[])', [$ids]);
        } catch (\Throwable $e) {
            $errors[] = 'E-mail: '.$e->getMessage();
        }

        if (! $errors) {
            DB::update("UPDATE alerts SET status='sent', sent_at=now(), last_error=NULL WHERE id = ANY(?::bigint[])", [$ids]);
            Log::info('alertas enviados', ['count' => count($pending)]);

            return count($pending);
        }
        $err = mb_substr(implode(' | ', $errors), 0, 1000);
        Log::error('falha ao enviar alertas', ['error' => $err]);
        DB::update(
            "UPDATE alerts SET status = CASE WHEN attempts >= ? THEN 'failed' ELSE 'pending' END, last_error=? WHERE id = ANY(?::bigint[])",
            [self::MAX_ATTEMPTS, $err, $ids],
        );

        return 0;
    }

    /** Discord aceita até 10 "embeds" por mensagem: agrupamos vários alertas numa mensagem só. */
    public function sendDiscord(array $items): void
    {
        $url = config('monitorly.discord_webhook_url');
        if (! $url || ! $items) {
            return;
        }
        foreach (array_chunk($items, 10) as $chunk) {
            $body = [
                'username' => 'Monitorly',
                'content' => count($chunk) > 1 ? '**'.count($chunk).' alertas**' : null,
                'embeds' => array_map(fn ($n) => [
                    'title' => mb_substr($n->title, 0, 250),
                    'description' => mb_substr($n->message, 0, 3500),
                    'url' => self::link($n),
                    'color' => self::COLORS[$n->level] ?? self::COLORS['info'],
                    'footer' => ['text' => Settings::ALERT_TYPES[$n->type] ?? $n->type],
                    'timestamp' => now()->toIso8601String(),
                ], $chunk),
            ];
            $res = Http::timeout(15)->post($url, $body);
            if (! $res->successful()) {
                throw new \RuntimeException('Discord respondeu '.$res->status().': '.mb_substr($res->body(), 0, 200));
            }
        }
    }

    /** Cada funcionário recebe UM e-mail com todos os alertas dele desta rodada. */
    public function sendEmails(array $items): void
    {
        if (! self::emailConfigured() || ! $items) {
            return;
        }
        $subs = DB::select('SELECT u.email, a.type FROM alert_subscriptions a JOIN users u ON u.id = a.user_id WHERE u.active');
        $byEmail = [];
        foreach ($items as $n) {
            foreach ($subs as $s) {
                if ($s->type === $n->type) {
                    $byEmail[$s->email][] = $n;
                }
            }
        }
        foreach ($byEmail as $email => $list) {
            $subject = count($list) === 1 ? "[Monitorly] {$list[0]->title}" : '[Monitorly] '.count($list).' alertas';
            $html = view('mail.alerts', ['alerts' => $list, 'colors' => self::COLORS])->render();
            Mail::html($html, fn ($m) => $m->to($email)->subject($subject));
        }
    }

    public function sendTest(string $channel, string $to): void
    {
        $n = (object) ['type' => 'recovered', 'title' => 'Teste do Monitorly', 'message' => 'Se você recebeu isto, as notificações estão funcionando.', 'level' => 'info', 'store_id' => null, 'incident_id' => null];
        if ($channel === 'discord') {
            if (! self::discordConfigured()) {
                throw new \RuntimeException('DISCORD_WEBHOOK_URL não configurado no .env');
            }
            $this->sendDiscord([$n]);
        } else {
            if (! self::emailConfigured()) {
                throw new \RuntimeException('MAIL_HOST não configurado no .env');
            }
            Mail::raw($n->message, fn ($m) => $m->to($to)->subject('[Monitorly] Teste'));
        }
    }
}
