<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketingCampaign extends Model
{
    protected $fillable = [
        'name',
        'segment_id',
        'direct_recipients',
        'template_id',
        'created_by',
        'status',
        'started_at',
        'subject',
        'preview_text',
        'from_name',
        'from_address',
        'reply_to',
        'cta_label',
        'cta_url',
        'html_snapshot',
        'signature_html_snapshot',
        'layout',
        'secondary_html_snapshot',
        'content_width',
        'scheduled_at',
        'completed_at',
        'planned_count',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'completed_at' => 'datetime',
            'direct_recipients' => 'array',
        ];
    }

    public function segment(): BelongsTo
    {
        return $this->belongsTo(MarketingSegment::class, 'segment_id')->withTrashed();
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MarketingTemplate::class, 'template_id')->withTrashed();
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(MarketingDelivery::class, 'campaign_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(MarketingCampaignRecipient::class, 'campaign_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(MarketingCampaignEvent::class, 'campaign_id');
    }
}
