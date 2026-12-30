<?php

namespace App\Rules;

use App\Platform\Mail\Application\SmtpUrl;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SmtpAddress implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (SmtpUrl::parse($value) === null) {
            $fail('The :attribute must be an address such as smtp://user:password@mail.example.com:587.');
        }
    }
}
