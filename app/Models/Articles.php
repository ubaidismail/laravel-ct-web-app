<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Articles extends Model
{
    protected $table = 'articles';

    protected $fillable = [
        'title',
        'content',
        'image',
        'author',
        'published_at',
        'status',
    ];

    protected $casts = ['status' => 'boolean', 'published_at' => 'datetime'];

    public function scopePublished($query)
    {
        return $query->where('status', true)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }
}
