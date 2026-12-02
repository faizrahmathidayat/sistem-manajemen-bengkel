<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesCategory;
use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateServiceCatalogRequest extends FormRequest
{
    use ValidatesCategory;

    public function authorize()
    {
        return $this->user()->can('service.edit');
    }

    public function rules()
    {
        return [
            'code' => ['required', 'string', 'max:30', Rule::unique('service_catalogs', 'code')->ignore($this->route('serviceCatalog'))],
            'name' => ['required', 'string', 'max:150'],
            'default_price' => ['required', 'numeric', 'min:0'],
            'category_id' => $this->categoryRule(Category::TYPE_SERVICE, $this->route('serviceCatalog')->category_id),
        ];
    }
}
