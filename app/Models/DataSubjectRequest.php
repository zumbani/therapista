<?php

namespace App\Models;

use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataSubjectRequest extends Model
{
    use HasPersonalData;

    protected $guarded = ['id'];

    protected $casts = [
        'due_on' => 'date',
        'completed_at' => 'datetime',
        'details' => 'encrypted',
        'name' => 'encrypted',
        'email' => 'encrypted',
        'outcome' => 'encrypted',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
