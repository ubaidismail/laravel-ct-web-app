<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketingCampaignRecipient extends Model
{
    protected $fillable = [
        'campaign_id',
        'contact_id',
        'email',
        'unsubscribe_token',
        'contact_snapshot',
        'tracking_token',
        'status',
        'attempt_count',
        'provider_message_id',
        'last_error',
        'queued_at',
        'sent_at',
        'delivered_at',
        'bounced_at',
    ];

    protected function casts(): array
    {
        return [
            'contact_snapshot' => 'array',
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'bounced_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(MarketingCampaign::class, 'campaign_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(MarketingContact::class, 'contact_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(MarketingCampaignEvent::class, 'recipient_id');
    }
}
