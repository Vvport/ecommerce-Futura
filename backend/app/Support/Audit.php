<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Registro de ações administrativas e acessos. */
class Audit
{
    public static function log(string $action, ?string $entity = null, $entityId = null, $details = null, ?int $userId = null): void
    {
        $req = request();
        DB::table('audit_log')->insert([
            'user_id' => $userId ?? $req->user()?->id,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId !== null ? (string) $entityId : null,
            'details' => $details !== null ? json_encode($details) : null,
            'ip' => $req->ip(),
        ]);
    }
}
