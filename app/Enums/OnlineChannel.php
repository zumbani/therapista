<?php

namespace App\Enums;

enum OnlineChannel: string
{
    use HasOptions;

    case Video = 'video';
    case Telephone = 'telephone';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Video => 'Video call',
            self::Telephone => 'Telephone call',
            self::Other => 'Other online arrangement',
        };
    }
}
