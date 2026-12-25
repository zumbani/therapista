<?php

namespace App\Enums;

/**
 * Keys of the rows in subscription_features. Which plan has which feature,
 * and every limit, is data that administrators edit. Code only names the key.
 */
enum Feature: string
{
    case Listing = 'directory_listing';
    case Enquiries = 'enquiries';
    case BasicAnalytics = 'basic_analytics';
    case AdvancedAnalytics = 'advanced_analytics';
    case Calendar = 'calendar';
    case OnlineBooking = 'online_booking';
    case InstantBooking = 'instant_booking';
    case Reminders = 'appointment_reminders';
    case GoogleCalendar = 'google_calendar';
    case WaitingList = 'waiting_list';
    case CoverPhoto = 'cover_photo';
    case Articles = 'articles';
    case Specialisations = 'max_specialisations';
    case Services = 'max_services';
    case Locations = 'max_locations';
}
