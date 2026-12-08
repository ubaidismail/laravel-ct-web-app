<?php

namespace App\Services;

class MarketingHtmlSanitizer
{
    public function sanitize(string $html): string
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previousErrorSetting = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="marketing-email-root">'.$html.'</div>',
            LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorSetting);

        if (! $loaded) {
            return '';
        }

        $xpath = new \DOMXPath($dom);
        $root = $xpath->query('//*[@id="marketing-email-root"]')->item(0);
        if (! $root instanceof \DOMElement) {
            return '';
        }

        foreach (['script', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'base'] as $tag) {
            $elements = iterator_to_array($root->getElementsByTagName($tag));
            foreach ($elements as $element) {
                $element->parentNode?->removeChild($element);
            }
        }

        $elements = [$root];
        foreach ($root->getElementsByTagName('*') as $element) {
            $elements[] = $element;
        }

        foreach ($elements as $element) {
            if (! $element instanceof \DOMElement) {
                continue;
            }

            foreach (iterator_to_array($element->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                $value = trim($attribute->value);
                if (str_starts_with($name, 'on') || $name === 'srcdoc') {
                    $element->removeAttribute($attribute->name);

                    continue;
                }

                if (in_array($name, ['href', 'src', 'xlink:href'], true) && ! $this->isSafeUrl($value)) {
                    $element->removeAttribute($attribute->name);
                }

                if ($name === 'style' && preg_match('/expression\s*\(|url\s*\(\s*["\']?\s*javascript:/i', $value)) {
                    $element->removeAttribute($attribute->name);
                }
            }
        }

        $rendered = '';
        foreach ($root->childNodes as $child) {
            $rendered .= $dom->saveHTML($child);
        }

        return $rendered;
    }

    private function isSafeUrl(string $url): bool
    {
        if ($url === '' || str_starts_with($url, '#') || str_starts_with($url, '/')) {
            return true;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https', 'mailto', 'cid'], true);
    }
}
