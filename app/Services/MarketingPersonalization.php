<?php

namespace App\Services;

class MarketingPersonalization
{
    /**
     * @param  array<string, mixed>  $contact
     */
    public function render(string $content, array $contact, bool $escapeHtml = true): string
    {
        $firstName = trim((string) ($contact['first_name'] ?? ''));
        $fullName = trim((string) ($contact['name'] ?? ''));

        if ($firstName === '' && $fullName !== '') {
            $firstName = preg_split('/\s+/', $fullName, 2)[0] ?? '';
        }

        if ($fullName === '') {
            $fullName = trim(implode(' ', array_filter([
                trim((string) ($contact['first_name'] ?? '')),
                trim((string) ($contact['last_name'] ?? '')),
            ])));
        }

        $contact['first_name'] = $firstName;
        $contact['name'] = $fullName;

        return preg_replace_callback(
            '/\{\{\s*([a-zA-Z0-9_.]+)(?:\s*\|\s*default\("([^"]*)"\))?\s*\}\}/',
            function (array $matches) use ($contact, $escapeHtml): string {
                $value = $contact;
                foreach (explode('.', $matches[1]) as $key) {
                    $value = is_array($value) ? ($value[$key] ?? null) : null;
                }

                $value = is_scalar($value) ? (string) $value : '';
                if ($value === '') {
                    $value = $matches[2] ?? '';
                }

                return $escapeHtml ? e($value) : $value;
            },
            $content,
        ) ?? $content;
    }
}
