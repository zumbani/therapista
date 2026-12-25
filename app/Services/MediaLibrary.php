<?php

namespace App\Services;

use App\Models\MediaFile;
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
    ];

    public function __construct(private readonly ImageService $images, private readonly VirusScanner $scanner, private readonly AuditLogger $audit) {}

    public function add(UploadedFile $file): MediaFile
    {
        $kind = $this->check($file);
        $name = Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 140, '');
        $extension = $kind === 'image' ? 'webp' : Str::lower($file->getClientOriginalExtension());
        $path = 'media/'.Str::lower(Str::random(10)).'/'.(Str::slug(Str::limit($name, 80, '')) ?: 'file').".{$extension}";
        $media = MediaFile::create([...$this->write($file, $kind, $path), 'kind' => $kind, 'path' => $path, 'name' => $name, 'uploaded_by' => Auth::id()]);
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
    private function check(UploadedFile $file): string
    {
        [$kind, $types] = self::TYPES[Str::lower($file->getClientOriginalExtension())] ?? [null, []];
        $refuse = fn (string $message) => throw ValidationException::withMessages(['file' => "{$file->getClientOriginalName()}: {$message}"]);

        if ($kind === null || ! in_array($file->getMimeType(), $types, true)) {
            $refuse('this type cannot be used. Choose a JPG, PNG, WebP, MP4, WebM, PDF, Word, Excel or PowerPoint file.');
        }

        if ($file->getSize() > self::LIMITS[$kind] * 1024 * 1024) {
            $refuse('the limit is '.self::LIMITS[$kind].' MB.');
        }

        if ($kind !== 'image' && $this->scanner->scan($file->getRealPath()) === VirusScanner::INFECTED) {
            $refuse('this file did not pass our security scan.');
        }

        return $kind;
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
