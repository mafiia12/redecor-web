<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable implements FilamentUser
{
    use Audited, Notifiable;

    public const ROLES = ['admin', 'editor', 'viewer'];

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed', 'is_active' => 'boolean', 'last_login_at' => 'datetime'];

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && in_array($this->role, self::ROLES, true);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function canEdit(): bool
    {
        return in_array($this->role, ['admin', 'editor'], true);
    }

    /** Signs the person out everywhere: used after a password, role or status change. */
    public function endSessions(?string $exceptSessionId = null): void
    {
        DB::table('sessions')->where('user_id', $this->id)
            ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))->delete();
        $this->forceFill(['remember_token' => null])->saveQuietly();
    }

    protected static function booted(): void
    {
        static::updated(function (User $u) {
            if ($u->wasChanged(['password', 'role', 'is_active'])) {
                $u->endSessions(auth()->id() === $u->id && $u->is_active ? session()->getId() : null);
            }
        });
    }
}
