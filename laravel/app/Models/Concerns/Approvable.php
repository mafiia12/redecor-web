<?php

namespace App\Models\Concerns;

use App\Models\Approval;
use App\Services\PhotoGuard;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * Shared by Project and Client: nothing is published without a current approval on record, and what is taken off the
 * site takes its photos with it.
 */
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
        static::updated(function ($model) {
            if ($model->wasChanged(['published', 'is_test', static::PERMISSION_COLUMN]) && ! $model->isPublic()) {
                app(PhotoGuard::class)->release($model->photoIds());
            }
        });
        // No arrow function here: a value returned from this event would keep the model's own listeners from running.
        static::deleting(function ($model) {
            $model->leaving = ['photos' => $model->photoIds(), 'public' => $model->isPublic()];
        });
        static::deleted(function ($model) {
            if (! $model->leaving['public']) {
                app(PhotoGuard::class)->dropFromPlaces($model->leaving['photos']);
            }
            app(PhotoGuard::class)->release($model->leaving['photos']);
        });
    }

    /** @var array{photos: array<int>, public: bool} what a row that is being deleted leaves behind */
    protected array $leaving = ['photos' => [], 'public' => true];

    /** @return array<int> the photos this item shows */
    abstract protected function photoIds(): array;

    /** What still keeps an approved item off the site, as a message, or null. */
    abstract public function publishBlocker(): ?string;

    /** Whether visitors can see it now. */
    public function isPublic(): bool
    {
        return static::publiclyVisible()->whereKey($this->getKey())->exists();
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
