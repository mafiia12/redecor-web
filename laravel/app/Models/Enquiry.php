<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Enquiry extends Model
{
    public const OPEN = ['new', 'contacted', 'quoted'];

    protected $guarded = [];

    protected $casts = ['next_follow_up' => 'date', 'notified_at' => 'datetime', 'area_m2' => 'float'];

    protected static function booted(): void
    {
        // Deleting a request removes the visitor's files as well as the row. The log keeps the reference only.
        static::deleting(fn (Enquiry $e) => Storage::disk('local')->delete($e->attachments()->get()->map->storagePath()->all()));
        static::deleted(fn (Enquiry $e) => AuditLog::record('delete', $e, ['reference' => $e->reference]));
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(EnquiryEvent::class)->orderByDesc('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(EnquiryAttachment::class);
    }

    public function scopeOverdue(Builder $q): Builder
    {
        return $q->whereIn('status', self::OPEN)->whereDate('next_follow_up', '<', today());
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, self::OPEN, true) && $this->next_follow_up?->lt(today());
    }

    public function log(string $kind, string $from = '', string $to = '', string $note = ''): void
    {
        $this->events()->create([
            'user_email' => auth()->user()?->email ?? 'system',
            'kind' => $kind, 'from_value' => $from, 'to_value' => $to, 'note' => $note,
        ]);
    }

    public function moveTo(string $status, string $note = ''): void
    {
        abort_unless(in_array($status, config('redecor.enquiry.statuses'), true), 422);
        if ($status === $this->status) {
            return;
        }
        $from = $this->status;
        $this->update(['status' => $status]);
        $this->log('status', $from, $status, $note);
    }

    public function assignTo(?User $user): void
    {
        if ($this->assigned_to_id === $user?->id) {
            return;
        }
        $from = $this->assignee?->email ?? '';
        $this->update(['assigned_to_id' => $user?->id]);
        $this->setRelation('assignee', $user);
        $this->log('assign', $from, $user?->email ?? '');
    }

    public function followUpOn(?string $date): void
    {
        $from = $this->next_follow_up?->toDateString() ?? '';
        if ($from === (string) $date) {
            return;
        }
        $this->update(['next_follow_up' => $date ?: null]);
        $this->log('follow_up', $from, (string) $date);
    }

    /** A chat with the person who wrote. People type local numbers, WhatsApp needs the country in front. */
    public function whatsappUrl(): string
    {
        $phone = strtr($this->phone, array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9)));
        $number = preg_replace('/^00|\D/', '', $phone);
        if (! preg_match('/^\s*(\+|00)/', $phone)) {
            // Country code and the shape of a number without it, the leading zero included or not.
            [$code, $local] = ['eg' => ['20', '/^0?(1\d{9})$/'], 'sa' => ['966', '/^0?(5\d{8})$/'], 'qa' => ['974', '/^(\d{8})$/']][$this->country] ?? ['', '/^$/'];
            $number = preg_match($local, $number, $hit) ? $code.$hit[1] : $number;
        }

        return 'https://wa.me/'.$number;
    }

    public static function nextReference(): string
    {
        do {
            $ref = 'RD-'.now()->format('ymd').'-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        } while (static::where('reference', $ref)->exists());

        return $ref;
    }
}
