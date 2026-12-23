<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    public static function record(string $action, Model|string $entity, array $changes = []): void
    {
        if ($changes === [] && $action === 'update') {
            return;
        }

        static::create([
            'user_email' => auth()->user()?->email ?? 'system',
            'action' => $action,
            'entity' => is_string($entity) ? $entity : class_basename($entity),
            'entity_id' => is_string($entity) ? '' : (string) $entity->getKey(),
            'changes' => $changes ?: null,
        ]);
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }
}
