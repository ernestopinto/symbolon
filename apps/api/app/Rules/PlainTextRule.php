<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class PlainTextRule implements ValidationRule
{
    public function __construct(
        private readonly bool $allowNewlines = false,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail("The {$attribute} field must be plain text.");

            return;
        }

        // Reject ASCII control characters (and CR/LF for single-line fields) to prevent CRLF/log/header injection.
        $controlPattern = $this->allowNewlines
            ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'
            : '/[\x00-\x1F\x7F]/';

        if (preg_match($controlPattern, $value) === 1) {
            $fail("The {$attribute} field contains invalid control characters.");

            return;
        }

        // Reject angle brackets / HTML tags so user fields remain strictly plain text (defense-in-depth against XSS).
        if (str_contains($value, '<') || str_contains($value, '>')) {
            $fail("The {$attribute} field must not contain HTML or angle brackets.");
        }
    }
}
