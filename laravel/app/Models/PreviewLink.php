<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

/** A private link that shows unpublished content until it expires or is stopped. Only the hash is stored. */
class PreviewLink extends Model
{
    use Audited;

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    protected $casts = ['expires_at' => 'datetime', 'revoked_at' => 'datetime', 'last_used_at' => 'datetime'];

    /** @return array{0: self, 1: string} the row and the link to copy (shown once) */
    public static function issue(string $label, int $days): array
    {
        $token = bin2hex(random_bytes(24));
        $row = static::create([
            'label' => $label,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(max(1, min($days, 60))),
            'created_by' => auth()->user()?->email ?? 'system',
        ]);

        return [$row, url('/preview/'.$token)];
    }

    public static function findUsable(string $token): ?self
    {
        return static::where('token_hash', hash('sha256', $token))->first()?->usable();
    }

    public function usable(): ?self
    {
        return $this->revoked_at === null && $this->expires_at->isFuture() ? $this : null;
    }
}
