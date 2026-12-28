<?php

namespace App\Domains\Accounts\Http\Requests;

use App\Domains\Accounts\Application\MemberVisibleSettings;
use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Sales\Application\InvoicePaymentLinks;
use App\Rules\PaymentLink;
use App\Support\Formatting\DateFormatter;
use App\Support\Formatting\TimeFormatter;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/**
 * The payload behind writing preferences: one map of option names to values.
 *
 * Only the values the application would break on are constrained: dates, time
 * zone, fiscal year and addresses, and the invoice payment link, which is
 * printed for customers to click and so must be a web address. The currency
 * is guarded by the controller once the books are open. The names are, a
 * little: the mail transport and module settings are refused, because each
 * has an endpoint of its own that validates it.
 */
class UpdateSettingsRequest extends FormRequest
{
    /**
     * Owner-only, but the gate that says so runs in the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'settings' => [
                'bail',
                'required',
                'array',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $visibility = app(MemberVisibleSettings::class);
                    $refused = array_filter(array_keys($value), fn (int|string $key): bool => $visibility->isPrivate((string) $key));

                    if ($refused !== []) {
                        $fail('These settings have their own page and cannot be changed here: '.implode(', ', $refused).'.');
                    }
                },
            ],
            'settings.pdf_filename_format' => ['nullable', 'string', 'max:255'],
            'settings.notification_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'settings.time_zone' => ['sometimes', 'nullable', 'timezone:all'],
            'settings.fiscal_year' => ['sometimes', $this->offeredOrStored('fiscal_year', array_column(config('invoiceshelf.fiscal_years'), 'value'))],
            'settings.carbon_date_format' => ['sometimes', $this->offeredOrStored('carbon_date_format', array_column(DateFormatter::get_list(), 'carbon_format_value'))],
            'settings.carbon_time_format' => ['sometimes', $this->offeredOrStored('carbon_time_format', array_column(TimeFormatter::get_list(), 'carbon_format_value'))],
            'settings.'.InvoicePaymentLinks::SETTING => ['nullable', 'string', 'max:'.InvoicePaymentLinks::MAX_LENGTH, new PaymentLink],
            'settings.'.InvoicePaymentLinks::QR_SETTING => ['sometimes', Rule::in(['YES', 'NO'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'settings.'.InvoicePaymentLinks::SETTING => 'payment link',
            'settings.'.InvoicePaymentLinks::QR_SETTING => 'QR code setting',
        ];
    }

    /**
     * Preferences the application keeps itself are dropped rather than refused:
     * the preferences page sends back every setting it was given, these
     * included, and nothing may change them.
     */
    protected function prepareForValidation(): void
    {
        $settings = $this->input('settings');

        if (! is_array($settings)) {
            return;
        }

        $visibility = app(MemberVisibleSettings::class);

        $this->merge(['settings' => array_filter(
            $settings,
            fn (int|string $key): bool => ! $visibility->isKeptByTheApplication((string) $key),
            ARRAY_FILTER_USE_KEY,
        )]);
    }

    /**
     * An emptied payment link or PDF filename format arrives as null
     * (ConvertEmptyStringsToNull), and a setting cannot hold null, so it is
     * stored as an empty string: no link, and PDFs named by their number.
     */
    protected function passedValidation(): void
    {
        $settings = $this->input('settings');

        foreach ([InvoicePaymentLinks::SETTING, 'pdf_filename_format'] as $option) {
            if (array_key_exists($option, $settings) && $settings[$option] === null) {
                $settings[$option] = '';
            }
        }

        $this->merge(['settings' => $settings]);
    }

    /**
     * One of the choices the form offers, or the value the company already
     * has: an older installation can hold one that is no longer offered, and
     * saving the form unchanged has to keep working.
     *
     * @param  array<int, string>  $offered
     */
    private function offeredOrStored(string $key, array $offered): In
    {
        $stored = CompanySetting::getSetting($key, $this->header('company'));

        return Rule::in(array_filter([...$offered, $stored], is_string(...)));
    }
}
