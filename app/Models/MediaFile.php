<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;

/** A picture, video or document in the media library. */
class MediaFile extends Model
{
    protected $guarded = ['id'];

    /** Without the domain, so that text keeps working when the domain changes. */
    public static function url(?string $path): ?string
    {
        return blank($path) ? null : (string) parse_url(Storage::disk('public')->url($path), PHP_URL_PATH);
    }

    /** The description read aloud in place of the picture. */
    public static function altFor(?string $path): string
    {
        return blank($path) ? '' : (string) self::where('path', $path)->value('alt');
    }

    public function extension(): string
    {
        return pathinfo($this->path, PATHINFO_EXTENSION);
    }

    /** @return array<string, mixed> */
    public function toListItem(): array
    {
        return [
            ...$this->only(['id', 'kind', 'path', 'name', 'alt', 'width', 'height']),
            'url' => self::url($this->path),
            'type' => strtoupper($this->extension()),
            'size' => Number::fileSize($this->size_bytes),
            'captions' => $this->kind === 'video' && Storage::disk('public')->exists("{$this->path}.vtt"),
            'date' => $this->created_at?->setTimezone(config('therapista.timezone'))->format('j M Y'),
        ];
    }
}
