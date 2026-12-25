<?php

namespace App\Enums;

enum EnquiryStatus: string
{
    use HasOptions;

    case New = 'new';
    case Read = 'read';
    case Contacted = 'contacted';
    case Resolved = 'resolved';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Read => 'Read',
            self::Contacted => 'Contacted',
            self::Resolved => 'Resolved',
            self::Archived => 'Archived',
        };
    }
}
