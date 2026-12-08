<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketingImportBatch extends Model
{
    protected $fillable = [
        'created_by',
        'file_name',
        'status',
        'field_mapping',
        'update_existing',
        'consent_confirmed',
        'total_rows',
        'created_count',
        'updated_count',
        'skipped_count',
        'invalid_count',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'field_mapping' => 'array',
            'update_existing' => 'boolean',
            'consent_confirmed' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    public function errors(): HasMany
    {
        return $this->hasMany(MarketingImportError::class, 'batch_id');
    }
}
