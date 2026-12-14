<?php

namespace App\Enums;

/*
 * What office time was for. Mosaic kept these as the phases of its "Office"
 * project; here they ride in an office entry's phase_code, with Mosaic's names
 * as the values, in the order people use them most.
 */
enum OfficeActivity: string
{
    case OfficeManagement = 'Office Management';
    case StatutoryHolidays = 'Statutory Holidays';
    case Training = 'Training';
    case Meetings = 'Meetings';
    case OfficeClosure = 'Office Closure';
    case BusinessDevelopment = 'Business Development/Prospecting';
    case OfficeEvents = 'Office Events (Beer O\'Clock)';
    case It = 'IT';

    public function label(): string
    {
        return match ($this) {
            self::OfficeManagement => __('Office management'),
            self::Meetings => __('Meetings'),
            self::Training => __('Training'),
            self::StatutoryHolidays => __('Statutory holidays'),
            self::OfficeClosure => __('Office closure'),
            self::BusinessDevelopment => __('Business development / prospecting'),
            self::OfficeEvents => __('Office events (Beer O’Clock)'),
            self::It => __('IT'),
        };
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
