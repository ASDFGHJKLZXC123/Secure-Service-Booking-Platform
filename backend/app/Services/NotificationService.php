<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\NotificationEventType;
use App\Models\Booking;
use App\Notifications\BookingEventNotification;
use Illuminate\Support\Collection;

class NotificationService
{
    public function sendNewBookingRequest(Booking $booking): void
    {
        $booking->loadMissing(['service', 'customer', 'provider.providerProfile']);

        $this->notifyParticipants($booking, NotificationEventType::NewBookingRequest);
    }

    public function sendBookingConfirmed(Booking $booking): void
    {
        $this->notifyParticipants($booking, NotificationEventType::BookingConfirmed);
    }

    public function sendBookingCancelled(Booking $booking): void
    {
        $this->notifyParticipants($booking, NotificationEventType::BookingCancelled);
    }

    public function sendBookingRescheduled(Booking $booking): void
    {
        $this->notifyParticipants($booking, NotificationEventType::BookingRescheduled);
    }

    public function sendBookingCompleted(Booking $booking): void
    {
        $this->notifyParticipants($booking, NotificationEventType::BookingCompleted);
    }

    public function sendUpcomingReminders(): int
    {
        $reminderMinutesBefore = (int) config('notifications.reminder_minutes_before', 120);
        $reminderWindowMinutes = (int) config('notifications.reminder_window_minutes', 30);

        $windowStart = now()->addMinutes($reminderMinutesBefore);
        $windowEnd = $windowStart->copy()->addMinutes($reminderWindowMinutes);

        $bookings = Booking::query()
            ->with(['service', 'customer', 'provider.providerProfile'])
            ->where('status', BookingStatus::Confirmed)
            ->whereNull('reminder_sent_at')
            ->whereBetween('starts_at', [$windowStart, $windowEnd])
            ->get();

        $bookings->each(function (Booking $booking): void {
            $this->notifyParticipants($booking, NotificationEventType::BookingReminder);

            $booking->forceFill([
                'reminder_sent_at' => now(),
            ])->save();
        });

        return $bookings->count();
    }

    private function notifyParticipants(Booking $booking, NotificationEventType $eventType): void
    {
        $booking->loadMissing(['service', 'customer', 'provider.providerProfile']);

        $recipients = Collection::make([$booking->customer, $booking->provider])
            ->filter()
            ->unique('id');

        foreach ($recipients as $recipient) {
            $recipient->notify(new BookingEventNotification(
                booking: $booking,
                eventType: $eventType,
            ));
        }
    }
}
