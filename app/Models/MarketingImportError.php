<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingImportError extends Model
{
    protected $fillable = ['batch_id', 'row_number', 'email', 'errors', 'row_data'];

    protected function casts(): array
    {
        return ['errors' => 'array', 'row_data' => 'array'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MarketingImportBatch::class, 'batch_id');
    }
}
