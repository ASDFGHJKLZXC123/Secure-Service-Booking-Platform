<?php

namespace App\Notifications;

use App\Enums\NotificationEventType;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingEventNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Booking $booking,
        private readonly NotificationEventType $eventType,
        private readonly ?string $customBody = null,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        $channels = ['database'];

        if (config('notifications.mail_enabled')) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject($this->titleFor($notifiable))
            ->greeting("Hello {$notifiable->name},")
            ->line($this->bodyFor($notifiable))
            ->line("Service: {$this->booking->service?->name}")
            ->line("Appointment time: {$this->booking->starts_at?->toDayDateTimeString()}")
            ->line("Current status: {$this->booking->status->value}");
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(User $notifiable): array
    {
        return [
            'event_type' => $this->eventType->value,
            'title' => $this->titleFor($notifiable),
            'body' => $this->bodyFor($notifiable),
            'booking' => [
                'id' => $this->booking->id,
                'status' => $this->booking->status->value,
                'starts_at' => $this->booking->starts_at?->toIso8601String(),
                'service_name' => $this->booking->service?->name,
                'customer_name' => $this->booking->customer?->name,
                'provider_name' => $this->booking->provider?->providerProfile?->business_name
                    ?? $this->booking->provider?->name,
            ],
        ];
    }

    private function titleFor(User $notifiable): string
    {
        return match ($this->eventType) {
            NotificationEventType::NewBookingRequest => 'New booking request',
            NotificationEventType::BookingConfirmed => 'Booking confirmed',
            NotificationEventType::BookingCancelled => 'Booking cancelled',
            NotificationEventType::BookingRescheduled => 'Booking rescheduled',
            NotificationEventType::BookingCompleted => 'Booking completed',
            NotificationEventType::BookingReminder => 'Appointment reminder',
        };
    }

    private function bodyFor(User $notifiable): string
    {
        if ($this->customBody) {
            return $this->customBody;
        }

        $isCustomer = $notifiable->id === $this->booking->customer_id;
        $serviceName = $this->booking->service?->name ?? 'your appointment';
        $counterparty = $isCustomer
            ? ($this->booking->provider?->providerProfile?->business_name ?? $this->booking->provider?->name ?? 'your provider')
            : ($this->booking->customer?->name ?? 'your customer');

        return match ($this->eventType) {
            NotificationEventType::NewBookingRequest => "A new booking request for {$serviceName} was created by {$counterparty}.",
            NotificationEventType::BookingConfirmed => $isCustomer
                ? "{$serviceName} with {$counterparty} is confirmed."
                : "{$serviceName} for {$counterparty} is confirmed and paid.",
            NotificationEventType::BookingCancelled => $isCustomer
                ? "{$serviceName} has been cancelled."
                : "{$serviceName} with {$counterparty} has been cancelled.",
            NotificationEventType::BookingRescheduled => $isCustomer
                ? "{$serviceName} has been rescheduled."
                : "{$serviceName} for {$counterparty} has been rescheduled.",
            NotificationEventType::BookingCompleted => $isCustomer
                ? "{$serviceName} has been marked completed."
                : "{$serviceName} for {$counterparty} has been marked completed.",
            NotificationEventType::BookingReminder => "Reminder: {$serviceName} starts soon.",
        };
    }
}
