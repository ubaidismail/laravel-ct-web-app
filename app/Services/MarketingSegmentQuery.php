<?php

namespace App\Services;

use App\Models\MarketingContact;
use App\Models\MarketingContactPropertyDefinition;
use App\Models\MarketingSegment;
use Illuminate\Database\Eloquent\Builder;

class MarketingSegmentQuery
{
    private const STANDARD_FIELDS = [
        'name',
        'email',
        'first_name',
        'last_name',
        'company',
        'job_title',
        'industry',
        'location',
    ];

    public function query(MarketingSegment $segment): Builder
    {
        $query = MarketingContact::query()
            ->where('subscription_status', 'subscribed')
            ->whereNull('unsubscribed_at')
            ->whereNotExists(function ($subquery): void {
                $subquery->selectRaw('1')
                    ->from('marketing_suppressions')
                    ->whereRaw('LOWER(marketing_suppressions.email) = LOWER(marketing_contacts.email)');
            });

        if ($segment->type === 'static') {
            return $query->whereIn('id', function ($subquery) use ($segment): void {
                $subquery->select('contact_id')
                    ->from('marketing_segment_contacts')
                    ->where('segment_id', $segment->id);
            });
        }

        $rules = $segment->rules;
        if (! is_array($rules) || ! is_array($rules['conditions'] ?? null)) {
            foreach ($segment->tags ?? [] as $tag) {
                $query->whereJsonContains('tags', $tag);
            }

            return $query;
        }

        $conditions = $rules['conditions'];
        if ($conditions !== []) {
            $this->applyGroup($query, $conditions, ($rules['match'] ?? 'all') === 'any' ? 'any' : 'all');
        }

        return $query;
    }

    private function applyGroup(Builder $query, array $conditions, string $match): void
    {
        $validConditions = array_values(array_filter($conditions, fn ($condition): bool => is_array($condition)));
        if ($validConditions === []) {
            return;
        }

        $query->where(function (Builder $nested) use ($validConditions, $match): void {
            foreach ($validConditions as $index => $condition) {
                $method = $index > 0 && $match === 'any' ? 'orWhere' : 'where';

                if (is_array($condition['conditions'] ?? null)) {
                    $nested->{$method}(function (Builder $group) use ($condition): void {
                        $this->applyGroup(
                            $group,
                            $condition['conditions'],
                            ($condition['match'] ?? 'all') === 'any' ? 'any' : 'all',
                        );
                    });

                    continue;
                }

                $nested->{$method}(function (Builder $ruleQuery) use ($condition): void {
                    $this->applyCondition($ruleQuery, $condition);
                });
            }
        });
    }

    private function applyCondition(Builder $query, array $condition): void
    {
        $field = (string) ($condition['field'] ?? '');
        $operator = (string) ($condition['operator'] ?? 'equals');
        $value = $condition['value'] ?? null;

        if ($field === 'tags' && in_array($operator, ['has_tag', 'not_has_tag'], true) && is_string($value) && $value !== '') {
            $operator === 'has_tag'
                ? $query->whereJsonContains('tags', $value)
                : $query->where(fn (Builder $nested) => $nested->whereNull('tags')->orWhereJsonDoesntContain('tags', $value));

            return;
        }

        if (! in_array($field, self::STANDARD_FIELDS, true)) {
            $customKey = str_starts_with($field, 'custom_properties.')
                ? substr($field, strlen('custom_properties.'))
                : '';
            $isCustomField = MarketingContactPropertyDefinition::query()
                ->where('key', $customKey)
                ->where('is_filterable', true)
                ->exists();
            if (! $isCustomField) {
                return;
            }
            $field = 'custom_properties->'.$customKey;
        }

        if ($operator === 'is_empty') {
            $query->where(fn (Builder $nested) => $nested->whereNull($field)->orWhere($field, ''));

            return;
        }
        if ($operator === 'is_not_empty') {
            $query->whereNotNull($field)->where($field, '!=', '');

            return;
        }

        if ($value === null || $value === '') {
            return;
        }

        $comparison = match ($operator) {
            'not_equals' => '!=',
            'greater_than' => '>',
            'greater_or_equal' => '>=',
            'less_than' => '<',
            'less_or_equal' => '<=',
            default => '=',
        };

        if ($operator === 'contains' || $operator === 'not_contains' || $operator === 'starts_with' || $operator === 'ends_with') {
            $escaped = addcslashes((string) $value, '\\%_');
            $pattern = match ($operator) {
                'starts_with' => $escaped.'%',
                'ends_with' => '%'.$escaped,
                default => '%'.$escaped.'%',
            };
            $query->where($field, $operator === 'not_contains' ? 'not like' : 'like', $pattern);

            return;
        }

        $query->where($field, $comparison, $value);
    }
}
