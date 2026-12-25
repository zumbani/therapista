<?php

namespace App\Http\Presenters;

use App\Models\BlogPost;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ArticlePresenter
{
    /** @return array<string, mixed> */
    public function card(BlogPost $post): array
    {
        return [
            'title' => $post->title,
            'slug' => $post->slug,
            'excerpt' => $post->excerpt ?: Str::limit(strip_tags(self::html($post->body)), 180),
            'category' => $post->category?->name,
            'author' => $post->therapist->display_name ?? $post->author_name ?? 'Therapista editorial team',
            'image' => $post->image_path ? Storage::disk('public')->url($post->image_path) : null,
            'date' => $post->published_at?->setTimezone(config('therapista.timezone'))->format('j F Y'),
            'minutes' => max(1, (int) round(str_word_count($post->body) / 200)),
        ];
    }

    /** Markdown to HTML with raw HTML removed, so authors cannot inject markup. */
    public static function html(?string $markdown): string
    {
        return Str::markdown((string) $markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }
}
