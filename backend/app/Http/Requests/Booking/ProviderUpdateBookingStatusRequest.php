<?php

namespace App\Http\Requests\Booking;

use App\Enums\BookingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProviderUpdateBookingStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => [
                'required',
                Rule::in([
                    BookingStatus::Confirmed->value,
                    BookingStatus::Completed->value,
                    BookingStatus::Cancelled->value,
                    BookingStatus::Rejected->value,
                ]),
            ],
        ];
    }
}
