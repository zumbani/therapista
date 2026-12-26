<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;

class ImageService
{
    /**
     * Shrink to fit and re-encode, without cropping.
     *
     * @return array{width: int, height: int}
     */
    public function fit(UploadedFile $file, string $path, int $width, int $height): array
    {
        $image = ImageManager::usingDriver(Driver::class)->decodePath($file->getRealPath())->scaleDown($width, $height);
        Storage::disk('public')->put($path, (string) $image->encode(new WebpEncoder(quality: 84)));

        return ['width' => $image->width(), 'height' => $image->height()];
    }

    /**
     * Crop, shrink and re-encode an upload as WebP. Re-encoding also strips
     * EXIF data, which can hold the place a photo was taken.
     */
    public function store(UploadedFile $file, string $folder, int $width, int $height, ?string $replaces = null): string
    {
        $image = ImageManager::usingDriver(Driver::class)->decodePath($file->getRealPath())->cover($width, $height);
        $path = $folder.'/'.Str::random(40).'.webp';

        Storage::disk('public')->put($path, (string) $image->encode(new WebpEncoder(quality: 82)));

        if ($replaces !== null) {
            Storage::disk('public')->delete($replaces);
        }

        return $path;
    }
}
