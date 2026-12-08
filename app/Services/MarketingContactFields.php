<?php

namespace App\Services;

use App\Models\MarketingContactPropertyDefinition;

class MarketingContactFields
{
    /**
     * @return array<string, string>
     */
    public function options(): array
    {
        return [
            'name' => 'Full name',
            'email' => 'Email',
            'first_name' => 'First name',
            'last_name' => 'Last name',
            'company' => 'Company',
            'job_title' => 'Job title',
            'industry' => 'Industry',
            'location' => 'Location',
            'tags' => 'Tags',
            ...MarketingContactPropertyDefinition::query()
                ->where('is_filterable', true)
                ->orderBy('label')
                ->get()
                ->mapWithKeys(fn (MarketingContactPropertyDefinition $property): array => [
                    'custom_properties.'.$property->key => $property->label,
                ])
                ->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function operators(): array
    {
        return [
            'equals' => 'is equal to',
            'not_equals' => 'is not equal to',
            'contains' => 'contains',
            'not_contains' => 'does not contain',
            'starts_with' => 'starts with',
            'ends_with' => 'ends with',
            'greater_than' => 'is greater than',
            'greater_or_equal' => 'is at least',
            'less_than' => 'is less than',
            'less_or_equal' => 'is at most',
            'is_empty' => 'is empty',
            'is_not_empty' => 'is known',
            'has_tag' => 'has tag',
            'not_has_tag' => 'does not have tag',
        ];
    }
}
