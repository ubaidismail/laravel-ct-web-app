<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketingContactPropertyDefinition extends Model
{
    protected $fillable = ['key', 'label', 'type', 'options', 'is_filterable'];

    protected function casts(): array
    {
        return ['options' => 'array', 'is_filterable' => 'boolean'];
    }
}
