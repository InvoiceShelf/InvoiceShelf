<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * A reference to a company's own record: a customer, an item, a tax type, a
 * payment method. A request may only name records of the company it acts in;
 * otherwise a member of one company could attach, and then read back, another
 * company's records through a document of their own.
 *
 * An empty value (null, an empty string or 0) means no reference and passes,
 * so whether the field is required stays the business of the other rules.
 */
class BelongsToCompany implements ValidationRule
{
    public function __construct(
        private readonly string $table,
        private readonly int|string|null $companyId,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return;
        }

        $found = is_scalar($value)
            && $this->companyId !== null
            && DB::table($this->table)
                ->where('id', $value)
                ->where('company_id', $this->companyId)
                ->exists();

        if (! $found) {
            $fail('The selected :attribute is invalid.');
        }
    }
}
