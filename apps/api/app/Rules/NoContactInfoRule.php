<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NoContactInfoRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        // Reject URLs and domains to prevent off-platform contact (FR-10 / chat safety).
        if (preg_match('/(?:https?:\/\/|www\.|[a-z0-9-]+\.(?:com|net|org|io|pt|eu|me|co|app|gg|ly|link)\b)/i', $value) === 1) {
            $fail('Links and website addresses are not allowed here.');

            return;
        }

        // Reject email addresses.
        if (preg_match('/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $value) === 1) {
            $fail('Email addresses are not allowed here.');

            return;
        }

        // Reject social handles (e.g. @username).
        if (preg_match('/(^|[\s(])@[a-z0-9._]{2,}/i', $value) === 1) {
            $fail('Social media handles are not allowed here.');

            return;
        }

        // Reject phone-like sequences containing 7 or more digits with optional separators.
        if (preg_match('/(?:\+?\d[\s.\-()]*){7,}/', $value) === 1) {
            $fail('Phone numbers are not allowed here.');

            return;
        }

        // Reject street/home addresses, postal codes, and explicit address sharing.
        if ($this->containsAddress($value)) {
            $fail('Street or home addresses are not allowed here. Use Find Me to propose a public meeting.');
        }
    }

    private function containsAddress(string $value): bool
    {
        $patterns = [
            // Portuguese / European street prefixes (e.g. "Rua das Flores 42", "Av. da Boavista").
            '/\b(?:rua|avenida|av\.|travessa|tv\.|praceta|alameda|calçada|calcada|estrada|urbaniza[çc][ãa]o)\s+(?:d[aeo]s?\s+)?[a-z\p{L}]{2,}/iu',
            // English street suffixes with house number (e.g. "221 Baker Street", "45 Oak Ave").
            '/\b\d{1,5}\s+[a-z\p{L}0-9.\'\-]{2,30}\s+(?:street|st\.?|avenue|ave\.?|road|rd\.?|boulevard|blvd\.?|lane|ln\.?|drive|dr\.?)\b/iu',
            // Street keyword + house number (e.g. "Street Main 12").
            '/\b(?:street|avenue|road|boulevard|lane|drive)\s+[a-z\p{L}0-9.\s\'\-]{2,35}\b\d{1,5}\b/iu',
            // Portuguese postal codes (e.g. 4050-253) or explicit address keywords.
            '/\b\d{4}-\d{3}\b/',
            '/\b(?:zip\s*code|postcode|postal\s*code|c[oó]digo\s*postal|minha\s+morada|morada\s*:|home\s+address|my\s+address)\b/iu',
            // Apartment / door numbers (e.g. "Apt 4B", "Porta 12", "3º Esq").
            '/\b(?:apt\.?|apartment|flat|porta|andar)\s*#?\d{1,4}\b/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $value) === 1) {
                return true;
            }
        }

        return false;
    }
}
