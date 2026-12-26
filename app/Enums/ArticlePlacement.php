<?php

namespace App\Enums;

/** Positions administrators fill by hand. Popular and trending also fill themselves from real reading figures. */
enum ArticlePlacement: string
{
    use HasOptions;

    case Hero = 'hero';
    case Featured = 'featured';
    case EditorsPick = 'editors_pick';
    case Popular = 'popular';
    case Trending = 'trending';
    case Seasonal = 'seasonal';
    case Homepage = 'homepage';

    public function label(): string
    {
        return match ($this) {
            self::Hero => 'Top of the Knowledge Hub',
            self::Featured => 'Featured articles',
            self::EditorsPick => 'Editor’s picks',
            self::Popular => 'Popular articles',
            self::Trending => 'Trending articles',
            self::Seasonal => 'Seasonal articles',
            self::Homepage => 'Therapista homepage',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::Hero => 'The first article here is the large one at the top. Without one, the newest featured article is used.',
            self::Popular => 'Fills itself with the most read articles of the last 90 days. Articles you add come first, and must have been read.',
            self::Trending => 'Fills itself with the most read articles of the last 14 days. Articles you add come first, and must have been read.',
            self::Homepage => 'Shown on the main homepage. The section stays hidden while this list is empty.',
            default => 'Hidden on the Knowledge Hub while this list is empty.',
        };
    }

    /** Lists that say something about how much an article is read. */
    public function needsReaders(): bool
    {
        return $this === self::Popular || $this === self::Trending;
    }
}
