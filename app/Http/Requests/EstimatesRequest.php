<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ChecksForUpdate;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Estimate;
use App\Rules\BelongsToCompany;
use App\Support\DocumentTotals;
use App\Support\MoneyConversion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EstimatesRequest extends FormRequest
{
    use ChecksForUpdate;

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
        $rules = [
            'estimate_date' => [
                'required',
            ],
            'expiry_date' => [
                'nullable',
            ],
            'customer_id' => [
                'required',
                new BelongsToCompany('customers', $this->header('company')),
            ],
            'estimate_number' => [
                'required',
                Rule::unique('estimates')->where('company_id', $this->header('company')),
            ],
            'exchange_rate' => [
                'nullable',
            ],
            'discount' => [
                'numeric',
                'required',
            ],
            'discount_val' => [
                'integer',
                'required',
            ],
            'sub_total' => [
                'integer',
                'required',
            ],
            'total' => [
                'integer',
                'numeric',
                'max:999999999999',
                'required',
            ],
            'tax' => [
                'required',
            ],
            'template_name' => [
                'required',
            ],
            'items.*.item_id' => ['nullable', new BelongsToCompany('items', $this->header('company'))],
            'items.*.taxes' => ['sometimes', 'array'],
            'items.*.taxes.*.tax_type_id' => ['nullable', new BelongsToCompany('tax_types', $this->header('company'))],
            'taxes' => ['sometimes', 'array'],
            'taxes.*.tax_type_id' => ['nullable', new BelongsToCompany('tax_types', $this->header('company'))],
            'items' => [
                'required',
                'array',
            ],
            'items.*.description' => [
                'nullable',
            ],
            'items.*' => [
                'required',
                'max:255',
            ],
            'items.*.name' => [
                'required',
            ],
            'items.*.quantity' => [
                'numeric',
                'required',
            ],
            'items.*.price' => [
                'integer',
                'required',
            ],
        ];

        $companyCurrency = CompanySetting::getSetting('currency', $this->header('company'));

        $customer = Customer::find($this->customer_id);

        if ($companyCurrency && $customer) {
            if ((string) $customer->currency_id !== $companyCurrency) {
                $rules['exchange_rate'] = [
                    'required',
                ];
            }
        }

        if ($this->isUpdate()) {
            $rules['estimate_number'] = [
                'required',
                Rule::unique('estimates')
                    ->ignore($this->route('estimate')->id)
                    ->where('company_id', $this->header('company')),
            ];
        }

        return $rules;
    }

    public function getEstimatePayload()
    {
        $company_currency = CompanySetting::getSetting('currency', $this->header('company'));
        $current_currency = $this->currency_id;
        $exchange_rate = $company_currency != $current_currency ? $this->exchange_rate : 1;
        $currency = Customer::find($this->customer_id)->currency_id;

        $tax_per_item = CompanySetting::getSetting('tax_per_item', $this->header('company')) ?? 'NO ';
        $discount_per_item = CompanySetting::getSetting('discount_per_item', $this->header('company')) ?? 'NO';

        // Recompute totals server-side from the line items (GHSA-8c69).
        $totals = DocumentTotals::compute(
            $this->items ?? [],
            $this->taxes ?? [],
            $this->discount_val,
            $tax_per_item,
            (bool) $this->tax_included,
            $discount_per_item
        );

        return collect($this->only([
            'estimate_date',
            'expiry_date',
            'estimate_number',
            'reference_number',
            'customer_id',
            'template_name',
            'notes',
            'discount',
            'discount_type',
            'discount_val',
            'tax_included',
            'sales_tax_type',
            'sales_tax_address_type',
        ]))
            ->merge([
                'creator_id' => $this->user()->id ?? null,
                'status' => $this->has('estimateSend') ? Estimate::STATUS_SENT : Estimate::STATUS_DRAFT,
                'company_id' => $this->header('company'),
                'tax_per_item' => $tax_per_item,
                'discount_per_item' => $discount_per_item,
                'sub_total' => $totals['sub_total'],
                'total' => $totals['total'],
                'tax' => $totals['tax'],
                'exchange_rate' => $exchange_rate,
                'base_discount_val' => MoneyConversion::toBaseMinor($this->discount_val, $exchange_rate),
                'base_sub_total' => MoneyConversion::toBaseMinor($totals['sub_total'], $exchange_rate),
                'base_total' => MoneyConversion::toBaseMinor($totals['total'], $exchange_rate),
                'base_tax' => MoneyConversion::toBaseMinor($totals['tax'], $exchange_rate),
                'currency_id' => $currency,
            ])
            ->toArray();
    }
}
