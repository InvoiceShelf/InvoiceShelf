<?php

namespace App\Http\Requests;

use App\Support\ReservedSettings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class SettingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'settings' => [
                'required',
                'array',
                function (string $attribute, mixed $value, Closure $fail): void {
                    foreach (array_keys((array) $value) as $key) {
                        if (ReservedSettings::includes((string) $key)) {
                            $fail("The {$key} setting cannot be changed here.");
                        }
                    }
                },
            ],
        ];
    }
}
