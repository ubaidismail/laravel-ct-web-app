<?php

namespace App\Services;

class MarketingEmailLayoutRenderer
{
    public function render(
        string $primaryContent,
        ?string $secondaryContent = null,
        string $layout = 'single_column',
        int $contentWidth = 600,
    ): string {
        $width = min(1200, max(320, $contentWidth));
        if ($layout === 'full_width') {
            return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;margin:0;text-align:left"><tr><td style="text-align:left">'.$primaryContent.'</td></tr></table>';
        }

        if ($layout === 'two_column') {
            return '<style>@media only screen and (max-width:600px){.marketing-column{display:block!important;width:100%!important;max-width:100%!important}}</style>'.
                '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;max-width:'.$width.'px;margin:0;text-align:left"><tr>'.
                '<td class="marketing-column" width="50%" valign="top" style="width:50%;padding:12px">'.$primaryContent.'</td>'.
                '<td class="marketing-column" width="50%" valign="top" style="width:50%;padding:12px">'.($secondaryContent ?? '').'</td>'.
                '</tr></table>';
        }

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;max-width:'.$width.'px;margin:0;text-align:left"><tr><td style="padding:20px;text-align:left">'.$primaryContent.'</td></tr></table>';
    }
}
