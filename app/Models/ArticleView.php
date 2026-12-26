<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One reader on one day. "visitor" is a keyed fingerprint, so the row cannot be traced to a person. */
class ArticleView extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date', 'viewed_at' => 'datetime', 'is_helpful' => 'boolean'];
}
