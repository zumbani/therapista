<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;

/** A picture, video or document in the media library. */
class MediaFile extends Model
{
    /** Smaller copies made of every article picture, by width. */
    public const SIZES = [480, 960];

    protected $guarded = ['id'];

    protected $casts = ['licence_confirmed_at' => 'datetime'];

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

    /** Lets a phone fetch a smaller copy. Only article pictures have them. */
    public function srcset(): ?string
    {
        if ($this->therapist_id === null || $this->kind !== 'image') {
            return null;
        }

        $sizes = array_filter(self::SIZES, fn (int $width) => $width < $this->width);

        return implode(', ', [...array_map(fn (int $width) => self::url($this->copy($width))." {$width}w", $sizes), self::url($this->path)." {$this->width}w"]);
    }

    public function copy(int $width): string
    {
        return substr($this->path, 0, -strlen($this->extension()) - 1)."-{$width}.{$this->extension()}";
    }

    public function extension(): string
    {
        return pathinfo($this->path, PATHINFO_EXTENSION);
    }

    /** @return array<string, mixed> */
    public function toListItem(): array
    {
        return [
            ...$this->only(['id', 'kind', 'path', 'name', 'alt', 'caption', 'credit', 'width', 'height']),
            'url' => self::url($this->path),
            'type' => strtoupper($this->extension()),
            'size' => Number::fileSize($this->size_bytes),
            'captions' => $this->kind === 'video' && Storage::disk('public')->exists("{$this->path}.vtt"),
            'date' => $this->created_at?->setTimezone(config('therapista.timezone'))->format('j M Y'),
        ];
    }

    /** @return BelongsTo<Therapist, $this> The practitioner who uploaded it for an article, if one did. */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }
}
