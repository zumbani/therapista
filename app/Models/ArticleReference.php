<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A source in an article's bibliography. */
class ArticleReference extends Model
{
    public const FIELDS = ['key', 'title', 'author', 'publication', 'published_on', 'doi', 'url', 'notes'];

    public $timestamps = false;

    protected $guarded = ['id'];
}
