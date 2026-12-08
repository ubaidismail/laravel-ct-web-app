<?php

namespace App\Services;

use App\Models\MarketingCampaignRecipient;
use Illuminate\Support\Facades\URL;

class MarketingLinkTracker
{
    public function instrument(string $html, MarketingCampaignRecipient $recipient): string
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previousErrorSetting = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="marketing-email-root">'.$html.'</div>',
            LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorSetting);

        $xpath = new \DOMXPath($dom);
        $root = $xpath->query('//*[@id="marketing-email-root"]')->item(0);
        if (! $root instanceof \DOMElement) {
            return $html;
        }

        foreach ($root->getElementsByTagName('a') as $link) {
            $href = trim($link->getAttribute('href'));
            if (! $this->isTrackableUrl($href)) {
                continue;
            }

            $link->setAttribute('href', URL::temporarySignedRoute(
                'email-marketing.click',
                now()->addYears(5),
                ['token' => $recipient->tracking_token, 'url' => $href],
            ));
        }

        $rendered = '';
        foreach ($root->childNodes as $child) {
            $rendered .= $dom->saveHTML($child);
        }

        return $rendered;
    }

    private function isTrackableUrl(string $url): bool
    {
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }
}
