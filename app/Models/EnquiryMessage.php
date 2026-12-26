<?php

namespace App\Models;

use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A reply in an enquiry. The first message is on the enquiry itself. */
class EnquiryMessage extends Model
{
    use HasPersonalData;

    protected $guarded = ['id'];

    protected $casts = [
        'is_from_client' => 'boolean',
        'body' => 'encrypted',
        'emailed_at' => 'datetime',
        'email_failed_at' => 'datetime',
    ];

    /** @return BelongsTo<Enquiry, $this> */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }
}
