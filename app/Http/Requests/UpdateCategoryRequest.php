<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize()
    {
        return $this->user()->can('category.edit');
    }

    protected function prepareForValidation()
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => mb_strtoupper(trim($this->input('name')))]);
        }
    }

    public function rules()
    {
        $category = $this->route('category');

        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('categories', 'name')->where('type', $category->type)->ignore($category),
            ],
        ];
    }
}
