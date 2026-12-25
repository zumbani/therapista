<?php

namespace App\Enums;

enum Role: string
{
    case Administrator = 'administrator';
    case VerificationAdministrator = 'verification-administrator';
    case SupportAdministrator = 'support-administrator';
    case Therapist = 'therapist';
    case Client = 'client';
    // Reserved for the Practice package. Nothing assigns it yet.
    case PracticeAdministrator = 'practice-administrator';

    /** @return list<self> */
    public static function staff(): array
    {
        return [self::Administrator, self::VerificationAdministrator, self::SupportAdministrator];
    }

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Administrator => Permission::cases(),
            self::VerificationAdministrator => [
                Permission::AccessAdmin, Permission::ViewTherapists, Permission::ReviewVerifications,
            ],
            self::SupportAdministrator => [
                Permission::AccessAdmin, Permission::ViewTherapists, Permission::ManageAccounts,
                Permission::ViewSubscriptions, Permission::ViewBookings, Permission::ManageSupport,
            ],
            default => [],
        };
    }
}
