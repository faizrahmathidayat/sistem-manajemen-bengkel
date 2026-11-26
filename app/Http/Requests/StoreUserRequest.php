<?php

namespace App\Http\Requests;

use App\Rules\AvailablePhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    public function authorize()
    {
        return $this->user()->can('user.create');
    }

    public function rules()
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'max:100', 'unique:users,username'],
            'telegram_chat_id' => ['nullable', 'string', 'max:20', function ($attribute, $value, $fail) {
                if ($value !== null && trim($value) !== '' && ! preg_match('/^-?\d{5,19}$/', trim($value))) {
                    $fail('Chat ID Telegram harus berupa angka (grup diawali tanda minus).');
                }
            }],
            'notify_enabled' => ['nullable', 'boolean'],
            'phone_number' => ['nullable', 'string', 'max:30', new AvailablePhoneNumber()],
            'password' => ['required', 'string', 'min:6'],
        ];
    }
}
