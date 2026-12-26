<?php

namespace App\Http\Presenters;

use App\Models\BlogPost;
use App\Models\MediaFile;
use App\Support\RichText;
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
            'excerpt' => filled($post->excerpt) ? RichText::plain($post->excerpt) : Str::limit(strip_tags(self::html($post->body)), 180),
            'category' => $post->category?->name,
            'author' => $post->therapist->display_name ?? $post->author_name ?? 'Therapista editorial team',
            'image' => MediaFile::url($post->image_path),
            'date' => $post->published_at?->setTimezone(config('therapista.timezone'))->format('j F Y'),
            'minutes' => max(1, (int) round(str_word_count($post->body) / 200)),
        ];
    }

    /** Markdown to HTML with raw HTML removed, so authors cannot inject markup. */
    public static function html(?string $markdown): string
    {
        $html = Str::markdown((string) $markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        // A video from the media library is written like a picture and becomes a player.
        return (string) preg_replace_callback('#<img src="(/storage/(media/[\w\-/.]+\.(?:mp4|webm)))" alt="([^"]*)"[^>]*>#', function (array $match): string {
            $captions = Storage::disk('public')->exists("{$match[2]}.vtt")
                ? "<track kind=\"captions\" src=\"{$match[1]}.vtt\" srclang=\"en\" label=\"English\" default>" : '';

            return "<video controls preload=\"metadata\" src=\"{$match[1]}\" aria-label=\"{$match[3]}\">{$captions}</video>";
        }, $html);
    }
}
