<?php

namespace App\Enums;

enum NotificationEventType: string
{
    case NewBookingRequest = 'new_booking_request';
    case BookingConfirmed = 'booking_confirmed';
    case BookingCancelled = 'booking_cancelled';
    case BookingRescheduled = 'booking_rescheduled';
    case BookingCompleted = 'booking_completed';
    case BookingReminder = 'booking_reminder';
}
