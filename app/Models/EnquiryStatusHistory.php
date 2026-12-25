<?php

namespace App\Models;

use App\Enums\EnquiryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnquiryStatusHistory extends Model
{
    protected $table = 'enquiry_status_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'from_status' => EnquiryStatus::class,
            'to_status' => EnquiryStatus::class,
        ];
    }

    /** @return BelongsTo<Enquiry, $this> */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }
}
