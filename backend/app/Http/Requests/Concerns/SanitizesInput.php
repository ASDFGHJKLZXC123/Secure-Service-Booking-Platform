<?php

namespace App\Http\Requests\Concerns;

trait SanitizesInput
{
    protected function prepareForValidation(): void
    {
        $this->merge($this->sanitizeValue($this->all()));
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    protected function sanitizeValue(mixed $value): mixed
    {
        if (is_array($value)) {
            $sanitized = [];

            foreach ($value as $key => $item) {
                $sanitized[$key] = $this->sanitizeValue($item);

                if ($key === 'email' && is_string($sanitized[$key])) {
                    $sanitized[$key] = mb_strtolower($sanitized[$key]);
                }
            }

            return $sanitized;
        }

        if (! is_string($value)) {
            return $value;
        }

        return trim(strip_tags($value));
    }
}
