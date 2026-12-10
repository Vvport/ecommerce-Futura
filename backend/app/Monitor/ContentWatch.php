<?php

namespace App\Monitor;

use App\Alerts\AlertQueue;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Alerta de mudança estranha: compara a página inicial com a "base" aceita
 * e avisa quando ela muda do nada (invasão, página trocada, erro de deploy).
 *
 * - Primeira vez: guarda o retrato como base, sem alertar.
 * - Mudança pequena (texto do dia a dia, produtos girando): a base acompanha sozinha.
 * - Mudança grande ou domínio externo novo: abre um alerta (um por vez por loja) e avisa
 *   por e-mail/Discord. Fica aberto até alguém aceitar a mudança como nova base.
 * - Se a página volta ao normal e não havia nada suspeito, o alerta fecha sozinho.
 */
class ContentWatch
{
    public function inspect(object $store, HttpResult $r): ?string
    {
        if (isset($store->content_watch) && ! $store->content_watch) {
            return null;
        }
        if (! $r->ok || $r->httpCode < 200 || $r->httpCode >= 300 || trim($r->body) === '') {
            return null; // site fora do ar já é tratado pelo monitor normal
        }
        if ($r->contentType && ! str_contains(strtolower($r->contentType), 'html')) {
            return null;
        }

        $now = PageFingerprint::fromHtml($r->body, $r->finalUrl);
        $baseRow = DB::table('page_baselines')->where('store_id', $store->id)->first();
        if (! $baseRow) {
            DB::table('page_baselines')->insert(['store_id' => $store->id, 'fingerprint' => json_encode($now)]);

            return 'baseline';
        }
        $base = json_decode($baseRow->fingerprint, true);
        $cmp = PageFingerprint::compare($base, $now, Settings::get('contentChangePercent'));
        $open = DB::table('content_changes')->where('store_id', $store->id)->where('status', 'aberta')->first();

        if (! $cmp['significant']) {
            // a base acompanha as mudanças pequenas; os domínios conhecidos só crescem (via aceite)
            DB::table('page_baselines')->where('store_id', $store->id)->update([
                'fingerprint' => json_encode([...$now, 'domains' => $base['domains']]), 'updated_at' => now(),
            ]);
            if ($open && ! $open->suspicious) {
                DB::table('content_changes')->where('id', $open->id)->update(['status' => 'normalizada', 'resolved_at' => now()]);
                $this->event($store, 'success', 'Página de '.$this->label($store).' voltou ao normal');

                return 'normalized';
            }

            return 'same';
        }

        $label = $this->label($store);
        $summary = implode("\n", array_map(fn ($x) => '• '.$x['text'], $cmp['reasons']));

        if ($open) {
            $known = json_decode($open->new_domains, true) ?: [];
            $extra = array_values(array_diff($cmp['new_domains'], $known));
            DB::table('content_changes')->where('id', $open->id)->update([
                'last_seen_at' => now(), 'seen_count' => DB::raw('seen_count + 1'), 'after' => json_encode($now),
                'reasons' => json_encode($cmp['reasons']), 'change_percent' => $cmp['change_percent'],
                'new_domains' => json_encode([...$known, ...$extra]), 'suspicious' => $open->suspicious || $cmp['suspicious'],
            ]);
            if ($extra) {
                // piorou: apareceu mais um domínio externo desde o primeiro aviso
                $this->alert($store, $open->id, true, "$label: mais domínio externo novo na página", $summary, 'content:'.$open->id.':'.md5(implode(',', $extra)));
            }

            return 'open';
        }

        $id = DB::table('content_changes')->insertGetId([
            'store_id' => $store->id, 'client_id' => $store->client_id, 'suspicious' => $cmp['suspicious'],
            'reasons' => json_encode($cmp['reasons']), 'new_domains' => json_encode($cmp['new_domains']),
            'change_percent' => $cmp['change_percent'], 'before' => json_encode($base), 'after' => json_encode($now),
        ]);
        $title = $cmp['suspicious'] ? "Possível invasão: código externo novo na página de {$store->name}" : "A página de {$store->name} mudou de forma estranha";
        $this->alert($store, $id, $cmp['suspicious'], $title, $summary, "content:$id");
        $this->event($store, $cmp['suspicious'] ? 'critical' : 'warning', "$label: ".($cmp['suspicious'] ? 'possível invasão (domínio externo novo)' : 'página mudou do nada'));

        return 'new';
    }

    /** Aceita a página atual como a nova base e fecha o alerta. */
    public static function accept(int $changeId, ?int $userId): ?object
    {
        return DB::transaction(function () use ($changeId, $userId) {
            $c = DB::selectOne("SELECT * FROM content_changes WHERE id=? AND status='aberta' FOR UPDATE", [$changeId]);
            if (! $c) {
                return null;
            }
            $after = json_decode($c->after, true);
            $base = json_decode((string) DB::table('page_baselines')->where('store_id', $c->store_id)->value('fingerprint'), true) ?: ['domains' => []];
            $after['domains'] = array_values(array_unique([...$base['domains'], ...$after['domains']]));
            sort($after['domains']);
            DB::table('page_baselines')->updateOrInsert(['store_id' => $c->store_id], [
                'fingerprint' => json_encode($after), 'updated_at' => now(), 'accepted_by' => $userId,
            ]);
            DB::table('content_changes')->where('id', $c->id)->update(['status' => 'aceita', 'resolved_at' => now(), 'resolved_by' => $userId]);

            return $c;
        });
    }

    private function alert(object $store, int $changeId, bool $suspicious, string $title, string $summary, string $key): void
    {
        AlertQueue::push('content_change', ($suspicious ? '🚨 ' : '🟠 ').$title,
            $this->label($store)."\nURL: {$store->url}\n\n$summary\n\n".($suspicious
                ? 'Confira com urgência se o código é de vocês. Se não for, pode ser invasão (ex.: script que rouba dados de cartão).'
                : 'Pode ser uma alteração legítima ou um erro de deploy. Se estiver tudo certo, aceite a mudança no painel.'),
            $suspicious ? 'critical' : 'warning', $key, $store->id, null, 100000);
    }

    private function event(object $store, string $level, string $message): void
    {
        DB::table('events')->insert(['store_id' => $store->id, 'client_id' => $store->client_id, 'type' => 'content_change', 'level' => $level, 'message' => $message]);
    }

    private function label(object $store): string
    {
        $client = $store->client_name ?? DB::table('clients')->where('id', $store->client_id)->value('name');

        return "{$store->name} ($client)";
    }
}
