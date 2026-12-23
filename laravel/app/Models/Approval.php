<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Append-only register. A change of mind is a new row, never an edit. */
class Approval extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['approval_date' => 'date', 'created_at' => 'datetime'];

    public static function record(Project|Client $subject, string $type, string $status, array $details = []): self
    {
        abort_unless(in_array($type, config('redecor.approval_types'), true), 422);
        abort_unless(in_array($status, config('redecor.approval_statuses'), true), 422);

        return DB::transaction(function () use ($subject, $type, $status, $details) {
            $row = static::create($details + [
                'subject_type' => $subject::APPROVAL_SUBJECT,
                'subject_id' => $subject->id,
                'approval_type' => $type,
                'status' => $status,
                'recorded_by' => auth()->user()?->email ?? 'system',
            ]);

            if ($type === $subject::REQUIRED_APPROVAL) {
                $subject->setAttribute($subject::PERMISSION_COLUMN, $status);
                // Losing the permission takes the item off the site in the same step.
                if ($status !== 'approved') {
                    $subject->published = false;
                }
                $subject->save();
            }
            AuditLog::record('approval:'.$status, $subject, ['type' => $type]);

            return $row;
        });
    }

    public function subject(): Project|Client|null
    {
        return $this->subject_type === 'client' ? Client::find($this->subject_id) : Project::find($this->subject_id);
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }
}
