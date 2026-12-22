<?php

namespace App\Models\Concerns;

use App\Models\Approval;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/** Shared by Project and Client: nothing is published without a current approval on record. */
trait Approvable
{
    public static function bootApprovable(): void
    {
        static::saving(function ($model) {
            if (! config('redecor.enforce_approvals') || ! $model->published || ! $model->isDirty('published')) {
                return;
            }
            if ($model->getAttribute(static::PERMISSION_COLUMN) !== 'approved') {
                throw ValidationException::withMessages(['published' => __('admin.needs_approval')]);
            }
        });
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class, 'subject_id')->where('subject_type', static::APPROVAL_SUBJECT);
    }

    public function permission(): string
    {
        return (string) ($this->getAttribute(static::PERMISSION_COLUMN) ?: 'none');
    }
}
