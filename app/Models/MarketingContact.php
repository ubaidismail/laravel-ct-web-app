<?php

namespace App\Models;

use App\Models\Concerns\HasMarketingTags;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class MarketingContact extends Model
{
    use HasMarketingTags;

    protected $fillable = [
        'email',
        'name',
        'first_name',
        'last_name',
        'company',
        'job_title',
        'industry',
        'location',
        'tags',
        'custom_properties',
        'unsubscribe_token',
        'unsubscribed_at',
        'subscription_status',
        'consented_at',
        'consent_source',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $contact): void {
            if (blank($contact->unsubscribe_token)) {
                $contact->unsubscribe_token = Str::random(64);
            }
        });
    }

    public function ensureUnsubscribeToken(): string
    {
        if (blank($this->unsubscribe_token)) {
            $this->unsubscribe_token = Str::random(64);
            $this->save();
        }

        return (string) $this->unsubscribe_token;
    }

    protected function casts(): array
    {
        return [
            'unsubscribed_at' => 'datetime',
            'consented_at' => 'datetime',
            'custom_properties' => 'array',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): string => Str::lower(trim((string) $value)),
        );
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(MarketingDelivery::class, 'contact_id');
    }

    public function segments(): BelongsToMany
    {
        return $this->belongsToMany(MarketingSegment::class, 'marketing_segment_contacts', 'contact_id', 'segment_id')
            ->withTimestamps();
    }

    public function campaignRecipients(): HasMany
    {
        return $this->hasMany(MarketingCampaignRecipient::class, 'contact_id');
    }
}
