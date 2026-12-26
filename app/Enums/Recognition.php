<?php

namespace App\Enums;

/** Thanks for contributing. Never a statement about clinical skill. */
enum Recognition: string
{
    use HasOptions;

    case Featured = 'featured';
    case Top = 'top';
    case MentalHealth = 'mental_health';
    case Relationships = 'relationships';
    case ChildDevelopment = 'child_development';
    case Wellness = 'wellness';

    public function label(): string
    {
        return match ($this) {
            self::Featured => 'Featured Contributor',
            self::Top => 'Top Contributor',
            self::MentalHealth => 'Mental Health Contributor',
            self::Relationships => 'Relationship Expert Contributor',
            self::ChildDevelopment => 'Child Development Contributor',
            self::Wellness => 'Wellness Contributor',
        };
    }
}
