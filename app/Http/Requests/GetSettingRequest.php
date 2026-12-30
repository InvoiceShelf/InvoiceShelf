<?php

namespace App\Http\Requests;

use App\Support\ReservedSettings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class GetSettingRequest extends FormRequest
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
            'key' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && ReservedSettings::includes($value)) {
                        $fail('This setting cannot be read here.');
                    }
                },
            ],
        ];
    }
}
