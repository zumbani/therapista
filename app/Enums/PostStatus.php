<?php

namespace App\Enums;

enum PostStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Submitted = 'submitted';
    case Published = 'published';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Submitted for review',
            self::Published => 'Published',
            self::Rejected => 'Changes requested',
        };
    }
}
