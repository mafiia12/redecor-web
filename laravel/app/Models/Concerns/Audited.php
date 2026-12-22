<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;

/** Records who created, changed or deleted a row from the admin panel. */
trait Audited
{
    public static function bootAudited(): void
    {
        static::created(fn ($m) => AuditLog::record('create', $m, $m->auditableChanges($m->getAttributes())));
        static::updated(fn ($m) => AuditLog::record('update', $m, $m->auditableChanges($m->getChanges())));
        static::deleted(fn ($m) => AuditLog::record('delete', $m));
    }

    public function auditableChanges(array $changes): array
    {
        unset($changes['updated_at'], $changes['created_at'], $changes['id'], $changes['remember_token'], $changes['last_login_at'], $changes['token_hash'], $changes['stored_name'], $changes['evidence_file']);
        if (array_key_exists('password', $changes)) {
            $changes['password'] = '[changed]';
        }

        return array_map(fn ($v) => is_string($v) ? mb_strimwidth($v, 0, 160, '…') : $v, $changes);
    }
}
