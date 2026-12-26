<?php

namespace App\Services;

use App\Models\Article;
use App\Models\MediaFile;
use App\Models\Therapist;
use App\Services\Articles\ArticleCache;
use App\Services\Articles\ArticleHtml;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pictures, video and documents that staff publish on the site. Everything here is
 * public. Practitioners' verification documents are kept apart, in DocumentVault.
 */
class MediaLibrary
{
    /** Office files are zip archives, and that is all some systems can tell about them. */
    private const ZIP = ['application/zip', 'application/octet-stream'];

    /** @var array<string, array{0: string, 1: list<string>}> extension => kind, accepted content types */
    private const TYPES = [
        'jpg' => ['image', ['image/jpeg']], 'jpeg' => ['image', ['image/jpeg']], 'png' => ['image', ['image/png']], 'webp' => ['image', ['image/webp']],
        'mp4' => ['video', ['video/mp4']], 'webm' => ['video', ['video/webm']],
        'pdf' => ['document', ['application/pdf']],
        'docx' => ['document', ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', ...self::ZIP]],
        'xlsx' => ['document', ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', ...self::ZIP]],
        'pptx' => ['document', ['application/vnd.openxmlformats-officedocument.presentationml.presentation', ...self::ZIP]],
    ];

    /** Megabytes. The web server and PHP must allow the largest: see docs/DEPLOYMENT.md. */
    private const LIMITS = ['image' => 10, 'video' => 100, 'document' => 20];

    /** @var array<string, list<string>> Everywhere an administrator can use a file. */
    private const USED_IN = [
        'cms_pages' => ['title', 'body', 'image_path'],
        'blog_posts' => ['title', 'body', 'image_path'],
        'categories' => ['name', 'landing_content', 'image_path'],
        'seo_landing_pages' => ['heading', 'intro'],
        'site_contents' => ['page', 'published', 'draft'],
        'articles' => ['title', 'content', 'featured_image', 'pending'],
        'article_categories' => ['name', 'image_path'],
    ];

    public function __construct(private readonly ImageService $images, private readonly VirusScanner $scanner, private readonly AuditLogger $audit) {}

    /** @param Therapist|null $owner The practitioner whose articles it is for. Their library holds pictures only. */
    public function add(UploadedFile $file, ?Therapist $owner = null): MediaFile
    {
        $kind = $this->check($file, $owner === null ? null : 'image');
        $name = Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 140, '');
        $extension = $kind === 'image' ? 'webp' : Str::lower($file->getClientOriginalExtension());
        $path = 'media/'.Str::lower(Str::random(10)).'/'.(Str::slug(Str::limit($name, 80, '')) ?: 'file').".{$extension}";
        $media = MediaFile::create([...$this->write($file, $kind, $path), 'kind' => $kind, 'path' => $path, 'name' => $name, 'uploaded_by' => Auth::id(), 'therapist_id' => $owner?->id]);

        if ($owner !== null) {
            $this->copies($file, $media);
        }

        $this->audit->record('media.added', $media, $name);

        return $media;
    }

    /** New contents at the same address, so that every page using the file is up to date at once. */
    public function replace(MediaFile $media, UploadedFile $file): void
    {
        $kind = $this->check($file);

        if ($kind !== $media->kind || ($kind !== 'image' && Str::lower($file->getClientOriginalExtension()) !== $media->extension())) {
            throw ValidationException::withMessages(['file' => 'Choose a file of the same type as the one it replaces.']);
        }

        $media->update($this->write($file, $kind, $media->path));

        if ($media->therapist_id !== null) {
            $this->copies($file, $media);
        }

        $this->audit->record('media.replaced', $media, $media->name);
    }

    public function addCaptions(MediaFile $media, UploadedFile $file): void
    {
        $text = (string) file_get_contents($file->getRealPath());

        if ($media->kind !== 'video' || ! preg_match('/^(\xEF\xBB\xBF)?WEBVTT\b/', $text) || ! mb_check_encoding($text, 'UTF-8')) {
            throw ValidationException::withMessages(['captions' => 'Captions must be a WebVTT file, which ends in .vtt.']);
        }

        Storage::disk('public')->put("{$media->path}.vtt", $text);
        $this->audit->record('media.captioned', $media, $media->name);
    }

    public function remove(MediaFile $media): void
    {
        $uses = $this->uses($media);

        if ($uses !== []) {
            throw ValidationException::withMessages(['delete' => 'Still used in: '.implode(', ', $uses).'. Remove it there first.']);
        }

        Storage::disk('public')->deleteDirectory(dirname($media->path));
        $this->audit->record('media.deleted', $media, $media->name);
        $media->delete();
    }

    /** Takes a practitioner's picture off the site at once, out of every article that shows it. */
    public function takeDown(MediaFile $media): void
    {
        $needle = '%'.basename(dirname($media->path)).'%';
        $html = app(ArticleHtml::class);

        Article::withTrashed()->where(fn ($query) => $query->whereLike('content', $needle)->orWhere('featured_image', $media->path)->orWhereLike('pending', $needle))
            ->each(function (Article $article) use ($media, $html): void {
                $pending = $article->pending;

                if ($pending !== null) {
                    $pending['content'] = $html->withoutPicture($pending['content'], $media->path);
                    $pending['featured_image'] = $pending['featured_image'] === $media->path ? null : $pending['featured_image'];
                }

                $article->fill([
                    'content' => $html->withoutPicture($article->content, $media->path), 'pending' => $pending,
                    'featured_image' => $article->featured_image === $media->path ? null : $article->featured_image,
                ])->save();
            });
        Storage::disk('public')->deleteDirectory(dirname($media->path));
        $this->audit->record('media.taken_down', $media, $media->name);
        $media->delete();
        app(ArticleCache::class)->flush();
    }

    /** @return list<string> */
    public function uses(MediaFile $media): array
    {
        // JSON columns store slashes escaped. The folder name is random, so it is enough to look for.
        $needle = '%'.basename(dirname($media->path)).'%';
        $found = [];

        foreach (self::USED_IN as $table => $columns) {
            $title = array_shift($columns);
            $names = DB::table($table)->where(fn ($query) => collect($columns)->each(fn (string $column) => $query->orWhere($column, 'like', $needle)))->pluck($title);
            array_push($found, ...$names->map(fn (string $name) => $table === 'site_contents' ? (string) config("content.{$name}.label", $name) : $name)->all());
        }

        return array_values(array_unique($found));
    }

    /** @return string The kind of file, once it is known to be safe to publish. */
    private function check(UploadedFile $file, ?string $only = null): string
    {
        [$kind, $types] = self::TYPES[Str::lower($file->getClientOriginalExtension())] ?? [null, []];
        $refuse = fn (string $message) => throw ValidationException::withMessages(['file' => "{$file->getClientOriginalName()}: {$message}"]);

        if ($kind === null || ! in_array($file->getMimeType(), $types, true)) {
            $refuse('this type cannot be used. Choose a JPG, PNG, WebP, MP4, WebM, PDF, Word, Excel or PowerPoint file.');
        }

        if ($only !== null && $kind !== $only) {
            $refuse('choose a JPG, PNG or WebP picture.');
        }

        if ($file->getSize() > self::LIMITS[$kind] * 1024 * 1024) {
            $refuse('the limit is '.self::LIMITS[$kind].' MB.');
        }

        if ($kind !== 'image' && $this->scanner->scan($file->getRealPath()) === VirusScanner::INFECTED) {
            $refuse('this file did not pass our security scan.');
        }

        return $kind;
    }

    /** Smaller copies beside the original, for phones and slow connections. */
    private function copies(UploadedFile $file, MediaFile $media): void
    {
        foreach (MediaFile::SIZES as $width) {
            if ($width < $media->width) {
                $this->images->fit($file, $media->copy($width), $width, 4000);
            }
        }
    }

    /** @return array<string, int|null> */
    private function write(UploadedFile $file, string $kind, string $path): array
    {
        $size = ['width' => null, 'height' => null];

        if ($kind === 'image') {
            $size = $this->images->fit($file, $path, 2000, 2000);
        } else {
            Storage::disk('public')->putFileAs(dirname($path), $file, basename($path));
        }

        return [...$size, 'size_bytes' => Storage::disk('public')->size($path)];
    }
}
