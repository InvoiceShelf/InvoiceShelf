<?php

namespace App\Domains\Accounts\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A company as the super administrator creates or edits one in Administration
 * → Companies. The owner may be any user of the installation. The currency is
 * asked for only when the company is created: it cannot change once there are
 * documents, and the company's own settings guard that.
 */
class AdminCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                Rule::unique('companies')->ignore($this->route('company')),
            ],
            'owner_id' => [
                'required',
                'integer',
                'exists:users,id',
            ],
            'vat_id' => [
                'nullable',
                'string',
            ],
            'tax_id' => [
                'nullable',
                'string',
            ],
            'currency' => $this->route('company') === null
                ? ['required', 'integer', Rule::exists('currencies', 'id')]
                : ['exclude'],
            'address' => ['nullable', 'array'],
            'address.name' => ['nullable', 'string'],
            'address.address_street_1' => ['nullable', 'string'],
            'address.address_street_2' => ['nullable', 'string'],
            'address.city' => ['nullable', 'string'],
            'address.state' => ['nullable', 'string'],
            'address.country_id' => ['nullable', 'exists:countries,id'],
            'address.zip' => ['nullable', 'string'],
            'address.phone' => ['nullable', 'string'],
        ];
    }

    /**
     * The company's own columns; the owner is set by CompanyService.
     *
     * @return array<string, mixed>
     */
    public function companyAttributes(): array
    {
        return $this->safe()->only(['name', 'vat_id', 'tax_id']);
    }
}
