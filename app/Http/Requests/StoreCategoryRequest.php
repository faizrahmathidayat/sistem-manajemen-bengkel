<?php

namespace App\Http\Requests;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
{
    public function authorize()
    {
        return $this->user()->can('category.create');
    }

    protected function prepareForValidation()
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => mb_strtoupper(trim($this->input('name')))]);
        }
    }

    public function rules()
    {
        return [
            'type' => ['required', 'string', Rule::in(array_keys(Category::TYPES))],
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('categories', 'name')->where('type', $this->input('type')),
            ],
        ];
    }
}
