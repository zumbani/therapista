<?php

namespace App\Enums;

enum Permission: string
{
    case AccessAdmin = 'access admin';
    case ViewTherapists = 'view therapists';
    case ManageTherapists = 'manage therapists';
    case ImpersonateTherapists = 'impersonate therapists';
    case ManageAccounts = 'manage accounts';
    case ReviewVerifications = 'review verifications';
    case ViewSubscriptions = 'view subscriptions';
    case ManageSubscriptions = 'manage subscriptions';
    case ViewBookings = 'view bookings';
    case ManageReferenceData = 'manage reference data';
    case ManageContent = 'manage content';
    case ModerateReviews = 'moderate reviews';
    case ManageSupport = 'manage support';
    case ManagePrivacy = 'manage privacy requests';
    case ViewReports = 'view reports';
    case ManageSettings = 'manage settings';
    case ManageStaff = 'manage staff';
    case ViewAuditLog = 'view audit log';
}
