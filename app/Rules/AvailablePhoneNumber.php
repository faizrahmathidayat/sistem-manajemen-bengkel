<?php

namespace App\Rules;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\Rule;

/**
 * A phone number must be valid and belong to no other user. Numbers are compared in their stored
 * form (628…), so 0812…, +62 812… and 62812… count as the same number. Inactive users count too:
 * the Telegram bot links accounts by this number.
 */
class AvailablePhoneNumber implements Rule
{
    protected $ignoreUserId;
    protected $message = 'Nomor HP tidak valid. Gunakan format 0812… atau 62812….';

    public function __construct(?int $ignoreUserId = null)
    {
        $this->ignoreUserId = $ignoreUserId;
    }

    public function passes($attribute, $value)
    {
        $phone = PhoneNumber::normalize($value);
        if ($phone === null) {
            return false;
        }

        $owner = User::where('phone_number', $phone)
            ->when($this->ignoreUserId, function ($query, $id) {
                $query->where('id', '!=', $id);
            })
            ->first();
        if ($owner) {
            $this->message = "Nomor HP sudah dipakai user {$owner->name} ({$owner->username}).";

            return false;
        }

        return true;
    }

    public function message()
    {
        return $this->message;
    }
}
