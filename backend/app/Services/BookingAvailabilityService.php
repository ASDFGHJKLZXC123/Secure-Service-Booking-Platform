<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class BookingAvailabilityService
{
    public function validateBookingWindow(
        Service $service,
        User $provider,
        CarbonInterface $startsAt,
        ?int $ignoreBookingId = null,
    ): CarbonInterface {
        if ($provider->role !== UserRole::Provider) {
            throw ValidationException::withMessages([
                'provider_id' => ['The selected user is not a provider.'],
            ]);
        }

        $offering = $provider->services()
            ->where('services.id', $service->id)
            ->wherePivot('is_active', true)
            ->first();

        if (! $offering || ! $service->is_active) {
            throw ValidationException::withMessages([
                'service_id' => ['This service is not available with the selected provider.'],
            ]);
        }

        if ($startsAt->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages([
                'starts_at' => ['Bookings must be scheduled in the future.'],
            ]);
        }

        $endsAt = $startsAt->copy()->addMinutes($service->duration_minutes);
        $weekday = (int) $startsAt->dayOfWeek;

        $availability = $provider->availability()
            ->where('is_active', true)
            ->where('day_of_week', $weekday)
            ->get();

        $matchesAvailability = $availability->contains(function ($entry) use ($startsAt, $endsAt): bool {
            $startTime = Carbon::parse($startsAt->format('Y-m-d').' '.$entry->start_time, $startsAt->timezone);
            $endTime = Carbon::parse($startsAt->format('Y-m-d').' '.$entry->end_time, $startsAt->timezone);

            return $startsAt->greaterThanOrEqualTo($startTime) && $endsAt->lessThanOrEqualTo($endTime);
        });

        if (! $matchesAvailability) {
            throw ValidationException::withMessages([
                'starts_at' => ['The selected time is outside the provider availability window.'],
            ]);
        }

        $blockedWindowExists = $provider->blockedWindows()
            ->where(function ($query) use ($startsAt, $endsAt): void {
                $query
                    ->whereBetween('starts_at', [$startsAt, $endsAt->copy()->subSecond()])
                    ->orWhereBetween('ends_at', [$startsAt->copy()->addSecond(), $endsAt])
                    ->orWhere(function ($overlapQuery) use ($startsAt, $endsAt): void {
                        $overlapQuery
                            ->where('starts_at', '<=', $startsAt)
                            ->where('ends_at', '>=', $endsAt);
                    });
            })
            ->exists();

        if ($blockedWindowExists) {
            throw ValidationException::withMessages([
                'starts_at' => ['The selected time is blocked by the provider.'],
            ]);
        }

        $conflictExists = Booking::query()
            ->where('provider_id', $provider->id)
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed])
            ->when($ignoreBookingId, fn ($query) => $query->where('id', '!=', $ignoreBookingId))
            ->where(function ($query) use ($startsAt, $endsAt): void {
                $query
                    ->whereBetween('starts_at', [$startsAt, $endsAt->copy()->subSecond()])
                    ->orWhereBetween('ends_at', [$startsAt->copy()->addSecond(), $endsAt])
                    ->orWhere(function ($overlapQuery) use ($startsAt, $endsAt): void {
                        $overlapQuery
                            ->where('starts_at', '<=', $startsAt)
                            ->where('ends_at', '>=', $endsAt);
                    });
            })
            ->exists();

        if ($conflictExists) {
            throw ValidationException::withMessages([
                'starts_at' => ['The selected time slot is already booked.'],
            ]);
        }

        return $endsAt;
    }

    /**
     * @return Collection<int, array{starts_at: string, ends_at: string}>
     */
    public function slotsForDate(Service $service, User $provider, CarbonInterface $date): Collection
    {
        if ($provider->role !== UserRole::Provider) {
            return collect();
        }

        $offering = $provider->services()
            ->where('services.id', $service->id)
            ->wherePivot('is_active', true)
            ->first();

        if (! $offering) {
            return collect();
        }

        $availability = $provider->availability()
            ->where('is_active', true)
            ->where('day_of_week', (int) $date->dayOfWeek)
            ->orderBy('start_time')
            ->get();

        return $availability->flatMap(function ($entry) use ($date, $provider, $service) {
            $cursor = Carbon::parse($date->format('Y-m-d').' '.$entry->start_time, $date->timezone);
            $endBoundary = Carbon::parse($date->format('Y-m-d').' '.$entry->end_time, $date->timezone);
            $slots = collect();

            while ($cursor->copy()->addMinutes($service->duration_minutes)->lessThanOrEqualTo($endBoundary)) {
                try {
                    $slotEnd = $this->validateBookingWindow($service, $provider, $cursor->copy());

                    $slots->push([
                        'starts_at' => $cursor->toIso8601String(),
                        'ends_at' => $slotEnd->toIso8601String(),
                    ]);
                } catch (ValidationException) {
                    // Skip unavailable slot.
                }

                $cursor->addMinutes($service->duration_minutes);
            }

            return $slots;
        })->values();
    }
}
