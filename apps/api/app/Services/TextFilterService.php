<?php

namespace App\Services;

class TextFilterService
{
    /**
     * Auto-filter unwanted markup, URLs, emails, social handles, and phone numbers
     * from one-way discovery interpretations (FR-10 + XSS defense-in-depth).
     */
    public function filterInterpretation(string $text): string
    {
        $clean = $this->stripMarkupAndControlChars($text, allowNewlines: false);
        $clean = $this->stripEmails($clean);
        $clean = $this->stripUrls($clean);
        $clean = $this->stripHandles($clean);
        $clean = $this->stripPhoneNumbers($clean);

        return trim((string) preg_replace('/\s{2,}/', ' ', $clean));
    }

    /**
     * Auto-filter unwanted markup, scripts, links, and control characters from post-cycle chat.
     */
    public function filterChatMessage(string $text): string
    {
        $clean = $this->stripMarkupAndControlChars($text, allowNewlines: true);
        $clean = $this->stripUrls($clean);
        $clean = (string) preg_replace('/[ \t]{2,}/', ' ', $clean);

        return trim($clean);
    }

    private function stripMarkupAndControlChars(string $value, bool $allowNewlines): string
    {
        // Remove script/style blocks completely including inner content.
        $clean = (string) preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $value);
        // Remove any remaining HTML tags and stray angle brackets.
        $clean = strip_tags($clean);
        $clean = str_replace(['<', '>'], '', $clean);

        $controlPattern = $allowNewlines
            ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'
            : '/[\x00-\x1F\x7F]/';

        return (string) preg_replace($controlPattern, ' ', $clean);
    }

    private function stripUrls(string $value): string
    {
        return (string) preg_replace(
            '/\b(?:https?:\/\/\S+|www\.\S+|[a-z0-9-]+\.(?:com|net|org|io|pt|eu|me|co|app|gg|ly|link)(?:\/\S*)?)/i',
            ' ',
            $value
        );
    }

    private function stripEmails(string $value): string
    {
        return (string) preg_replace(
            '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i',
            ' ',
            $value
        );
    }

    private function stripHandles(string $value): string
    {
        return (string) preg_replace(
            '/(^|[\s(])@[a-z0-9._]{2,}/i',
            '$1',
            $value
        );
    }

    private function stripPhoneNumbers(string $value): string
    {
        return (string) preg_replace(
            '/(?:\+?\d[\s.\-()]*){7,}/',
            ' ',
            $value
        );
    }
}
