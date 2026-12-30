<?php

namespace App\Http\Requests;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyRequest extends FormRequest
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
                Rule::unique('companies')->ignore($this->header('company'), 'id'),
            ],
            'vat_id' => [
                'nullable',
            ],
            'tax_id' => [
                'nullable',
            ],
            // The slug is the address of the customer portal, so two companies
            // cannot share one. One that already does may still be saved.
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::when(
                    $this->slug !== Company::query()->whereKey($this->header('company'))->value('slug'),
                    ['alpha_dash', Rule::unique('companies', 'slug')->ignore($this->header('company'), 'id')],
                ),
            ],
            'address.country_id' => [
                'required',
            ],
        ];
    }

    public function getCompanyPayload()
    {
        return collect($this->validated())
            ->only([
                'name',
                'slug',
                'vat_id',
                'tax_id',
            ])
            ->toArray();
    }
}
