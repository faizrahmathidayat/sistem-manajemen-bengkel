<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rule;

trait ValidatesCategory
{
    /**
     * A category must match the item type and be active, except the one
     * already assigned to the record being edited.
     */
    protected function categoryRule(string $type, ?int $currentId = null): array
    {
        return [
            'nullable',
            'integer',
            Rule::exists('categories', 'id')
                ->where('type', $type)
                ->where(function ($query) use ($currentId) {
                    $query->where('is_active', true)
                        ->when($currentId, fn ($inner) => $inner->orWhere('id', $currentId));
                }),
        ];
    }
}
