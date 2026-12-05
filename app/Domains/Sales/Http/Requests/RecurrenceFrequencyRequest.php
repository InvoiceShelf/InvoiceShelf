<?php

namespace App\Domains\Sales\Http\Requests;

use App\Rules\CronFrequency;
use Illuminate\Foundation\Http\FormRequest;

class RecurrenceFrequencyRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('inclusive')) {
            $parsed = filter_var($this->input('inclusive'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $this->merge(['inclusive' => $parsed]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'frequency' => ['required', 'string', new CronFrequency],
            'starts_at' => ['nullable', 'date'],
            'inclusive' => ['sometimes', 'boolean'],
        ];
    }
}
