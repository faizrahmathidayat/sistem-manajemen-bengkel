<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesCategory;
use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSparepartBranchRequest extends FormRequest
{
    use ValidatesCategory;

    public function authorize()
    {
        return $this->user()->can('update', $this->route('sparepartBranch'));
    }

    public function rules()
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'category_id' => $this->categoryRule(Category::TYPE_SPAREPART, $this->route('sparepartBranch')->sparepart->category_id),
            'rack_id' => ['nullable', 'integer', 'exists:racks,id'],
            'selling_price' => ['required', 'integer', 'min:0'],
            'minimum_stock' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
