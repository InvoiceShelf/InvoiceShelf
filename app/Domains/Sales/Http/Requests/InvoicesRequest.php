<?php

namespace App\Domains\Sales\Http\Requests;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Metadata\Http\Requests\Concerns\ValidatesCustomFields;
use App\Domains\Sales\Application\Composition\InvoiceAttributes;
use App\Domains\Sales\Application\InvoicePaymentLinks;
use App\Domains\Sales\Models\Invoice;
use App\Platform\Pdf\Rules\PdfTemplateExists;
use App\Rules\BelongsToCompany;
use App\Rules\PaymentLink;
use App\Support\Http\ChecksForUpdate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\Validator;

/**
 * Validates the invoice write surface and assembles the attributes the service
 * layer persists. Money arrives as integer minor units.
 */
class InvoicesRequest extends FormRequest
{
    use ChecksForUpdate;
    use Concerns\ValidatesDocumentTaxPlaceholders;
    use ValidatesCustomFields;

    /**
     * Gatekeeping happens in the controller, against the invoice itself.
     */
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
            'invoice_date' => 'required',
            'due_date' => 'nullable',
            'customer_id' => ['required', new BelongsToCompany('customers', $this->header('company'))],
            'invoice_number' => ['required', $this->uniqueNumber()],
            'exchange_rate' => $this->foreignCurrency() ? 'required' : 'nullable',
            'discount' => 'numeric|required',
            'discount_val' => 'integer|required',
            'sub_total' => 'numeric|required',
            'total' => 'numeric|max:999999999999|required',
            'tax' => 'required',
            'template_name' => ['required', new PdfTemplateExists('invoice')],
            'payment_link' => ['nullable', 'string', 'max:'.InvoicePaymentLinks::MAX_LENGTH, new PaymentLink],
            'items' => 'required|array',
            'items.*' => 'required|max:255',
            'items.*.description' => 'nullable|string|max:65000',
            'items.*.name' => 'required',
            'items.*.quantity' => 'numeric|max:999999999999|required',
            'items.*.price' => 'numeric|max:999999999999|required',
            'items.*.item_id' => ['nullable', new BelongsToCompany('items', $this->header('company'))],
            'items.*.taxes' => ['sometimes', 'array'],
            'items.*.taxes.*.tax_type_id' => ['nullable', new BelongsToCompany('tax_types', $this->header('company'))],
            'taxes' => ['sometimes', 'array'],
            'taxes.*.tax_type_id' => ['nullable', new BelongsToCompany('tax_types', $this->header('company'))],
            ...$this->customFieldRules(),
            ...$this->customFieldRules('items.*.custom_fields'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateDocumentTaxPlaceholders($validator);
        $this->validateCustomFieldAnswers($validator);
        $this->validateCustomFieldAnswers($validator, 'items.*.custom_fields');
    }

    /**
     * The stored attributes for a create or an update.
     *
     * @return array<string, mixed>
     */
    public function getInvoicePayload(): array
    {
        return InvoiceAttributes::fromInput($this->all(), $this->header('company'), $this->user()?->id);
    }

    /**
     * Numbers are unique inside a company; on a replace the invoice being
     * written is exempt from its own number.
     */
    private function uniqueNumber(): Unique
    {
        $rule = Rule::unique('invoices')->where('company_id', $this->header('company'));

        return $this->isUpdate()
            ? $rule->ignore($this->route('invoice')->id)
            : $rule;
    }

    /**
     * True when the billed customer settles in something other than the
     * company's own currency, which makes a rate mandatory.
     */
    private function foreignCurrency(): bool
    {
        $homeCurrency = CompanySetting::getSetting('currency', $this->header('company'));
        $billed = Customer::find($this->customer_id);

        if (! $homeCurrency || ! $billed) {
            return false;
        }

        return (string) $billed->currency_id !== $homeCurrency;
    }
}
