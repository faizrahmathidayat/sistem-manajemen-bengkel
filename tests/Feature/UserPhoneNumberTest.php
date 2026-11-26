<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GrantsPermissions;
use Tests\TestCase;

class UserPhoneNumberTest extends TestCase
{
    use RefreshDatabase, GrantsPermissions;

    protected function admin(): User
    {
        $admin = User::factory()->create();
        foreach (['user.view', 'user.create', 'user.edit'] as $code) {
            $this->grantGlobal($admin, $code);
        }

        return User::find($admin->id);
    }

    public function test_phone_numbers_are_normalised_to_international_format(): void
    {
        $this->assertSame('6281234567890', PhoneNumber::normalize('0812-3456-7890'));
        $this->assertSame('6281234567890', PhoneNumber::normalize('+62 812 3456 7890'));
        $this->assertSame('6281234567890', PhoneNumber::normalize('6281234567890'));
        $this->assertNull(PhoneNumber::normalize('abc'));
        $this->assertNull(PhoneNumber::normalize('123'));
        $this->assertNull(PhoneNumber::normalize(''));
        $this->assertNull(PhoneNumber::normalize(null));
    }

    public function test_contact_fields_are_rendered_inside_the_create_and_edit_forms(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();

        $pages = [
            '/users/create' => route('users.store'),
            "/users/{$target->id}" => route('users.update', $target),
        ];

        foreach ($pages as $url => $action) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();

            // Anything printed outside @section would land in front of the layout.
            $this->assertStringStartsWith('<!', ltrim($html), "{$url} prints content before the layout");

            $dom = new \DOMDocument();
            libxml_use_internal_errors(true);
            $dom->loadHTML($html);
            libxml_clear_errors();
            $xpath = new \DOMXPath($dom);

            foreach (['phone_number', 'telegram_chat_id', 'notify_enabled'] as $field) {
                $this->assertGreaterThan(
                    0,
                    $xpath->query("//form[@action='{$action}']//input[@name='{$field}']")->length,
                    "{$field} is not inside the form on {$url}"
                );
            }
        }
    }

    public function test_a_number_used_by_another_user_is_rejected_whatever_its_format(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create(['username' => 'pemilik', 'is_active' => false]);
        $owner->forceFill(['phone_number' => '628111222333'])->save();
        $other = User::factory()->create();

        foreach (['08111222333', '+62 811-1222-333', '628111222333'] as $i => $same) {
            $this->actingAs($admin)->post('/users', [
                'name' => 'Baru', 'username' => "baru{$i}", 'password' => 'secret123', 'is_active' => 1, 'phone_number' => $same,
            ])->assertSessionHasErrors('phone_number');
            $this->assertNull(User::where('username', "baru{$i}")->first());

            $this->actingAs($admin)->put("/users/{$other->id}", [
                'name' => $other->name, 'username' => $other->username, 'is_active' => 1, 'phone_number' => $same,
            ])->assertSessionHasErrors('phone_number');
            $this->assertNull($other->fresh()->phone_number);
        }

        $this->assertStringContainsString('pemilik', session('errors')->first('phone_number'));
    }

    public function test_a_user_keeps_their_own_number_and_empty_numbers_may_repeat(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create();
        $owner->forceFill(['phone_number' => '628111222333'])->save();

        $this->actingAs($admin)->put("/users/{$owner->id}", [
            'name' => 'Ganti Nama', 'username' => $owner->username, 'is_active' => 1, 'phone_number' => '08111222333',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('628111222333', $owner->fresh()->phone_number);

        foreach (['kosong1', 'kosong2'] as $username) {
            $this->actingAs($admin)->post('/users', [
                'name' => $username, 'username' => $username, 'password' => 'secret123', 'is_active' => 1, 'phone_number' => '',
            ])->assertSessionHasNoErrors()->assertRedirect();
        }
    }

    public function test_edit_form_saves_a_normalised_number_and_rejects_garbage(): void
    {
        $target = User::factory()->create();

        $this->actingAs($this->admin())->put("/users/{$target->id}", [
            'name' => $target->name, 'username' => $target->username, 'is_active' => 1,
            'phone_number' => '0812 3456 7890',
        ])->assertRedirect();
        $this->assertSame('6281234567890', $target->fresh()->phone_number);

        $this->actingAs($this->admin())->put("/users/{$target->id}", [
            'name' => $target->name, 'username' => $target->username, 'is_active' => 1,
            'phone_number' => 'bukan nomor',
        ])->assertSessionHasErrors('phone_number');
        $this->assertSame('6281234567890', $target->fresh()->phone_number);
    }

    public function test_the_number_can_be_cleared_and_is_set_on_create(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/users', [
            'name' => 'Budi', 'username' => 'budi', 'password' => 'secret123', 'is_active' => 1,
            'phone_number' => '08111222333',
        ])->assertRedirect();
        $budi = User::where('username', 'budi')->firstOrFail();
        $this->assertSame('628111222333', $budi->phone_number);

        $this->actingAs($admin)->put("/users/{$budi->id}", [
            'name' => 'Budi', 'username' => 'budi', 'is_active' => 1, 'phone_number' => '',
        ])->assertRedirect();
        $this->assertNull($budi->fresh()->phone_number);
    }
}
