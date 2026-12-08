<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class MarketingCampaignMail extends Mailable
{
    public function __construct(
        public string $subjectLine,
        public string $htmlBody,
        public string $senderAddress,
        public string $senderName,
        public ?string $replyToAddress = null,
        public ?string $unsubscribeUrl = null,
        public ?string $messageId = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->senderAddress, $this->senderName),
            replyTo: $this->replyToAddress ? [new Address($this->replyToAddress)] : [],
            subject: $this->subjectLine,
        );
    }

    public function headers(): Headers
    {
        $headers = [];
        if ($this->unsubscribeUrl) {
            $headers['List-Unsubscribe'] = '<'.$this->unsubscribeUrl.'>';
            $headers['List-Unsubscribe-Post'] = 'List-Unsubscribe=One-Click';
        }

        return new Headers(messageId: $this->messageId, text: $headers);
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->htmlBody);
    }
}
