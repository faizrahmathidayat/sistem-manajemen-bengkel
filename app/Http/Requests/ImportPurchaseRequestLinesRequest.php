<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImportPurchaseRequestLinesRequest extends FormRequest
{
    public function authorize()
    {
        $branchId = (int) $this->input('branch_id');

        return $branchId && $this->user()->hasPermissionToInBranch('purchase_request.create', $branchId);
    }

    public function rules()
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
        ];
    }

    /** The app has no Indonesian language files, and these messages are shown to the user as-is. */
    public function messages()
    {
        return [
            'file.required' => 'Pilih file yang akan diimport.',
            'file.file' => 'File gagal diunggah.',
            'file.uploaded' => 'File gagal diunggah.',
            'file.mimes' => 'File harus berformat xlsx atau xls.',
            'file.max' => 'Ukuran file maksimal 5 MB.',
        ];
    }
}
