<?php

namespace App\Domains\Catalog\Http\Requests;

use App\Domains\Metadata\Http\Requests\Concerns\ValidatesCustomFields;
use App\Rules\BelongsToCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

/**
 * Incoming payload for creating or editing a catalog item.
 *
 * Only what describes the item is taken from the client. The owning company,
 * the creator and the currency are stamped from the request context further
 * down, so they are absent from the rules and never survive validation even
 * when a client sends them. Item taxes ride along outside these rules and are
 * read straight off the request by the controller.
 */
class ItemsRequest extends FormRequest
{
    use ValidatesCustomFields;

    /**
     * Access is settled by the item policy in the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Mirror the item form bounds: name must be at least 2 characters,
     * description caps at 65000 characters, and price must be numeric.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'price' => ['required', 'numeric', 'max:999999999999'],
            'unit_id' => ['nullable', new BelongsToCompany('units', $this->header('company'))],
            'description' => ['nullable', 'string', 'max:65000'],
            'taxes' => ['sometimes', 'nullable', 'array'],
            'taxes.*' => ['array'],
            'taxes.*.tax_type_id' => ['nullable', new BelongsToCompany('tax_types', $this->header('company'))],
            ...$this->customFieldRules(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateCustomFieldAnswers($validator);
    }

    /**
     * The columns written to the catalogue item.
     *
     * The answers arrive alongside them and are persisted separately, as do the
     * taxes, so they are taken out here rather than left for the model to ignore.
     *
     * @return array<string, mixed>
     */
    public function getItemPayload(): array
    {
        return Arr::except($this->withoutCustomFields($this->validated()), ['taxes']);
    }
}
