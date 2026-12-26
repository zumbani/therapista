<?php

namespace App\Enums;

enum ArticleReportReason: string
{
    use HasOptions;

    case Harmful = 'harmful';
    case Confidentiality = 'confidentiality';
    case Misleading = 'misleading';
    case Copyright = 'copyright';
    case Offensive = 'offensive';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Harmful => 'It could harm someone',
            self::Confidentiality => 'It identifies a client or patient',
            self::Misleading => 'It is wrong or misleading',
            self::Copyright => 'It uses someone else’s work',
            self::Offensive => 'It is offensive',
            self::Other => 'Something else',
        };
    }

    public function isUrgent(): bool
    {
        return $this === self::Harmful || $this === self::Confidentiality;
    }
}
