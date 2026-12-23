<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnquiryAttachment extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime', 'size' => 'integer'];

    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    /** Relative to the private disk, which the web server cannot reach. */
    public function storagePath(): string
    {
        return 'enquiries/'.$this->stored_name;
    }
}
