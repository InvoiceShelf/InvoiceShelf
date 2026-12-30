<?php

namespace App\Http\Requests;

use App\Rules\BelongsToCompany;
use Illuminate\Foundation\Http\FormRequest;

class ItemsRequest extends FormRequest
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
            'name' => [
                'required',
            ],
            'price' => [
                'required',
            ],
            'unit_id' => [
                'nullable',
                new BelongsToCompany('units', $this->header('company')),
            ],
            'description' => [
                'nullable',
            ],
            'taxes' => [
                'sometimes',
                'nullable',
                'array',
            ],
            'taxes.*' => [
                'array',
            ],
            'taxes.*.tax_type_id' => [
                'nullable',
                new BelongsToCompany('tax_types', $this->header('company')),
            ],
        ];
    }
}
