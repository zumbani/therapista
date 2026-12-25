<?php

namespace App\Enums;

enum ReviewStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Disputed = 'disputed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting moderation',
            self::Approved => 'Published',
            self::Rejected => 'Rejected',
            self::Disputed => 'Under dispute',
        };
    }
}
