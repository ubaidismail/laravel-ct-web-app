<?php

namespace App\Models;

use App\Models\Concerns\HasMarketingTags;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MarketingSegment extends Model
{
    use HasMarketingTags;
    use SoftDeletes;

    protected $fillable = ['name', 'tags', 'created_by', 'type', 'rules', 'description'];

    protected function casts(): array
    {
        return ['rules' => 'array'];
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(MarketingCampaign::class, 'segment_id');
    }

    public function contactsQuery(): Builder
    {
        return app(\App\Services\MarketingSegmentQuery::class)->query($this);
    }

    public function staticContacts(): BelongsToMany
    {
        return $this->belongsToMany(MarketingContact::class, 'marketing_segment_contacts', 'segment_id', 'contact_id')
            ->withTimestamps();
    }
}
