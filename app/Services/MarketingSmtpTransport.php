<?php

namespace App\Services;

use App\Models\MarketingChannel;
use Illuminate\Validation\ValidationException;

class MarketingSmtpTransport
{
    public function configure(MarketingChannel $channel): void
    {
        if (! $channel->host || ! $channel->from_address) {
            throw ValidationException::withMessages([
                'channel' => 'Configure an active SMTP channel before sending.',
            ]);
        }

        if ($channel->username && ! $channel->password) {
            throw ValidationException::withMessages([
                'channel' => 'The configured SMTP username requires a password.',
            ]);
        }

        config([
            'mail.mailers.marketing' => [
                'transport' => 'smtp',
                'scheme' => match ($channel->encryption) {
                    'ssl' => 'smtps',
                    'tls' => 'smtp',
                    default => null,
                },
                'host' => $channel->host,
                'port' => $channel->port,
                'username' => $channel->username,
                'password' => $channel->password,
                'timeout' => 15,
                'local_domain' => parse_url(config('app.url'), PHP_URL_HOST),
            ],
        ]);
        app('mail.manager')->purge('marketing');
    }
}
