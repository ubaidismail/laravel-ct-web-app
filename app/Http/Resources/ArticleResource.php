<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ArticleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'slug'         => $this->slug,
            'title'        => $this->title,
            'excerpt'      => Str::limit(strip_tags($this->content), 160),
            'content'      => $this->when($request->routeIs('articles.show'), $this->content),
            'image'        => Storage::disk('public')->url($this->image),
            'author'       => $this->author,
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}