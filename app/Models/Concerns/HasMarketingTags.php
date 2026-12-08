<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;

trait HasMarketingTags
{
    protected function tags(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): array => $this->normalizeTags($value),
            set: fn (mixed $value): string => json_encode($this->normalizeTags($value), JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return list<string>
     */
    private function normalizeTags(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded)
                ? $decoded
                : explode(',', is_string($decoded) ? $decoded : $value);
        }

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($tag): string => mb_strtolower(trim((string) $tag)),
            $value,
        ), fn (string $tag): bool => $tag !== '')));
    }
}
