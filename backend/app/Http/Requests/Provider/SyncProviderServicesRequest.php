<?php

namespace App\Http\Requests\Provider;

use Illuminate\Foundation\Http\FormRequest;

class SyncProviderServicesRequest extends FormRequest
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
            'services' => ['required', 'array'],
            'services.*.service_id' => ['required', 'exists:services,id'],
            'services.*.custom_price' => ['required', 'numeric', 'min:0'],
            'services.*.is_active' => ['required', 'boolean'],
        ];
    }
}
