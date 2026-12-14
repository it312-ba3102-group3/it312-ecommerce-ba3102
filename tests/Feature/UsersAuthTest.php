<?php

namespace Tests\Feature;

use App\Contracts\UserServiceInterface;
use App\Models\User;
use App\Modules\Users\Models\Address;
use App\Modules\Users\Services\UserService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class UsersAuthTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_customer_can_register_log_in_and_log_out(): void
    {
        $this->post(route('register'), [
            'name' => 'New Customer',
            'email' => 'new.customer@test.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice'));

        $this->assertAuthenticated();

        $this->post(route('logout'))
            ->assertRedirect(route('catalog.index'));
        $this->assertGuest();

        $this->post(route('login'), [
            'email' => 'new.customer@test.test',
            'password' => 'password123',
        ])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_failed_login_is_rejected(): void
    {
        $this->post(route('login'), [
            'email' => 'customer@shop.test',
            'password' => 'incorrect-password',
        ])
            ->assertRedirect()
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_guests_are_redirected_from_profile_and_address_pages(): void
    {
        $this->get(route('account.edit'))->assertRedirect(route('login'));
        $this->get(route('addresses.index'))->assertRedirect(route('login'));
        $this->get(route('addresses.create'))->assertRedirect(route('login'));
    }

    public function test_customer_can_update_profile_and_password(): void
    {
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();

        $this->actingAs($customer)
            ->put(route('account.update'), [
                'name' => 'Updated Customer',
                'email' => 'customer.updated@test.test',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'name' => 'Updated Customer',
            'email' => 'customer.updated@test.test',
        ]);

        $this->actingAs($customer)
            ->put(route('account.password'), [
                'current_password' => 'password',
                'password' => 'newpassword123',
                'password_confirmation' => 'newpassword123',
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check('newpassword123', $customer->fresh()->password));
    }

    public function test_profile_rejects_duplicate_email_and_wrong_current_password(): void
    {
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();
        $originalEmail = $customer->email;

        $this->actingAs($customer)
            ->put(route('account.update'), [
                'name' => 'Customer',
                'email' => 'admin@shop.test',
            ])
            ->assertSessionHasErrors('email');

        $this->assertSame($originalEmail, $customer->fresh()->email);

        $this->put(route('account.password'), [
            'current_password' => 'incorrect-password',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $customer->fresh()->password));
    }

    public function test_customer_can_view_profile_and_address_pages(): void
    {
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();
        $address = $customer->addresses()->create($this->addressData());

        $this->actingAs($customer)
            ->get(route('account.edit'))
            ->assertOk()
            ->assertSee('Account Settings')
            ->assertSee('Change Password');

        $this->get(route('addresses.index'))
            ->assertOk()
            ->assertSee('Address Book')
            ->assertSee('Test Recipient');

        $this->get(route('addresses.create'))
            ->assertOk()
            ->assertSee('Add Address');

        $this->get(route('addresses.edit', $address))
            ->assertOk()
            ->assertSee('Edit Address')
            ->assertSee('Test Recipient');
    }

    public function test_password_reset_forms_render(): void
    {
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();
        $token = Password::createToken($customer);

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Forgot Password');

        $this->get(route('password.reset', ['token' => $token, 'email' => $customer->email]))
            ->assertOk()
            ->assertSee('Reset Password');
    }

    public function test_address_crud_sets_default_and_rejects_another_users_address(): void
    {
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();
        $admin = User::where('email', 'admin@shop.test')->firstOrFail();

        $this->actingAs($customer)
            ->post(route('addresses.store'), $this->addressData())
            ->assertRedirect(route('addresses.index'));

        $address = Address::where('user_id', $customer->id)->firstOrFail();
        $this->assertTrue($address->is_default);

        $this->actingAs($admin)
            ->patch(route('addresses.default', $address))
            ->assertForbidden();

        $this->actingAs($customer)
            ->put(route('addresses.update', $address), [
                ...$this->addressData(),
                'recipient' => 'Updated Recipient',
            ])
            ->assertRedirect(route('addresses.index'));

        $this->assertDatabaseHas('addresses', [
            'id' => $address->id,
            'recipient' => 'Updated Recipient',
        ]);

        $secondAddress = $customer->addresses()->create([
            ...$this->addressData(),
            'recipient' => 'Second Address',
            'is_default' => false,
        ]);

        $this->actingAs($customer)
            ->patch(route('addresses.default', $secondAddress))
            ->assertRedirect(route('addresses.index'));

        $this->actingAs($customer)
            ->delete(route('addresses.destroy', $address))
            ->assertRedirect();

        $this->assertDatabaseMissing('addresses', ['id' => $address->id]);
    }

    public function test_address_creation_requires_required_fields(): void
    {
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();

        $this->actingAs($customer)
            ->post(route('addresses.store'), [
                'recipient' => 'Test Recipient',
                'phone' => '09171234567',
            ])
            ->assertSessionHasErrors(['street', 'city', 'province']);

        $this->assertDatabaseCount('addresses', 0);
    }

    public function test_address_owner_is_required_for_every_address_action(): void
    {
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();
        $admin = User::where('email', 'admin@shop.test')->firstOrFail();
        $address = $customer->addresses()->create($this->addressData());

        $this->actingAs($admin)
            ->get(route('addresses.edit', $address))
            ->assertForbidden();

        $this->put(route('addresses.update', $address), $this->addressData())
            ->assertForbidden();

        $this->patch(route('addresses.default', $address))
            ->assertForbidden();

        $this->delete(route('addresses.destroy', $address))
            ->assertForbidden();

        $this->assertDatabaseHas('addresses', ['id' => $address->id, 'user_id' => $customer->id]);
    }

    public function test_default_address_cannot_be_deleted_until_another_is_selected(): void
    {
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();
        $default = $customer->addresses()->create($this->addressData());
        $other = $customer->addresses()->create([
            ...$this->addressData(),
            'recipient' => 'Another Recipient',
            'is_default' => false,
        ]);

        $this->actingAs($customer)
            ->delete(route('addresses.destroy', $default))
            ->assertSessionHasErrors('address');

        $this->assertDatabaseHas('addresses', ['id' => $default->id]);

        $this->patch(route('addresses.default', $other))
            ->assertRedirect(route('addresses.index'));

        $this->assertDatabaseHas('addresses', ['id' => $default->id, 'is_default' => false]);
        $this->assertDatabaseHas('addresses', ['id' => $other->id, 'is_default' => true]);
        $this->assertSame(1, $customer->addresses()->where('is_default', true)->count());

        $this->delete(route('addresses.destroy', $default))
            ->assertRedirect(route('addresses.index'));

        $this->assertDatabaseMissing('addresses', ['id' => $default->id]);
    }

    public function test_default_address_falls_back_to_most_recent_address(): void
    {
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();
        $older = $customer->addresses()->create([
            ...$this->addressData(),
            'recipient' => 'Older',
            'is_default' => false,
        ]);
        $newer = $customer->addresses()->create([
            ...$this->addressData(),
            'recipient' => 'Newer',
            'is_default' => false,
        ]);

        $service = app(UserServiceInterface::class);

        $this->assertSame($newer->id, $service->getDefaultAddress($customer->id)->id);
        $this->assertNotSame($older->id, $service->getDefaultAddress($customer->id)->id);
        $this->assertNull($service->getDefaultAddress(0));
    }

    public function test_default_address_service_is_bound_and_returns_null_without_addresses(): void
    {
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();
        $service = app(UserServiceInterface::class);

        $this->assertInstanceOf(UserService::class, $service);
        $this->assertNull($service->getDefaultAddress($customer->id));
    }

    public function test_default_address_service_returns_explicit_default_for_requested_user(): void
    {
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();
        $admin = User::where('email', 'admin@shop.test')->firstOrFail();
        $customerAddress = $customer->addresses()->create([
            ...$this->addressData(),
            'is_default' => true,
        ]);
        $adminAddress = $admin->addresses()->create([
            ...$this->addressData(),
            'is_default' => true,
        ]);

        $service = app(UserServiceInterface::class);

        $this->assertSame($customerAddress->id, $service->getDefaultAddress($customer->id)->id);
        $this->assertNotSame($adminAddress->id, $service->getDefaultAddress($customer->id)->id);
        $this->assertNull($service->getDefaultAddress(0));
    }

    public function test_forgot_password_sends_reset_notification(): void
    {
        Notification::fake();
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();

        $this->post(route('password.email'), ['email' => $customer->email])
            ->assertRedirect()
            ->assertSessionHas('status', 'If an account exists for that email, a password reset link has been sent.');

        Notification::assertSentTo($customer, ResetPassword::class);
    }

    public function test_forgot_password_response_does_not_reveal_unknown_email(): void
    {
        Notification::fake();

        $this->post(route('password.email'), ['email' => 'unknown@shop.test'])
            ->assertRedirect()
            ->assertSessionHas('status', 'If an account exists for that email, a password reset link has been sent.');

        Notification::assertNothingSent();
    }

    public function test_password_reset_rejects_invalid_and_expired_tokens(): void
    {
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();
        $token = Password::createToken($customer);

        $this->post(route('password.update'), [
            'token' => 'not-the-token',
            'email' => $customer->email,
            'password' => 'resetpassword123',
            'password_confirmation' => 'resetpassword123',
        ])->assertSessionHasErrors('email');

        DB::table('password_reset_tokens')
            ->where('email', $customer->email)
            ->update(['created_at' => now()->subMinutes(61)]);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $customer->email,
            'password' => 'resetpassword123',
            'password_confirmation' => 'resetpassword123',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $customer->fresh()->password));
    }

    public function test_password_reset_updates_the_password_and_consumes_the_token(): void
    {
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();
        $token = Password::createToken($customer);
        Event::fake([PasswordReset::class]);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $customer->email,
            'password' => 'resetpassword123',
            'password_confirmation' => 'resetpassword123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('resetpassword123', $customer->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $customer->email]);
        Event::assertDispatched(PasswordReset::class);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $customer->email,
            'password' => 'anotherpassword123',
            'password_confirmation' => 'anotherpassword123',
        ])->assertSessionHasErrors('email');
    }

    public function test_registration_sends_email_verification_notification(): void
    {
        Notification::fake();

        $this->post(route('register'), [
            'name' => 'Unverified Customer',
            'email' => 'unverified@test.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
            ->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'unverified@test.test')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_verified_user_can_open_signed_verification_link(): void
    {
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())],
        );

        $this->actingAs($user)
            ->get($url)
            ->assertRedirect(route('catalog.index'))
            ->assertSessionHas('success');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_user_can_resend_verification_notification(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_profile_email_change_requires_verification_again(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('account.update'), [
                'name' => $user->name,
                'email' => 'changed-email@test.test',
            ])
            ->assertRedirect();

        $updated = $user->fresh();
        $this->assertSame('changed-email@test.test', $updated->email);
        $this->assertFalse($updated->hasVerifiedEmail());
        Notification::assertSentTo($updated, VerifyEmail::class);
    }

    public function test_admin_can_list_users_and_change_roles(): void
    {
        $admin = User::where('email', 'admin@shop.test')->firstOrFail();
        $customer = User::where('email', 'customer@shop.test')->firstOrFail();

        $this->actingAs($customer)
            ->get(route('admin.users.index'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee($customer->email);

        $this->patch(route('admin.users.update-role', $customer), ['role' => 'admin'])
            ->assertRedirect();

        $this->assertTrue($customer->fresh()->isAdmin());

        $this->patch(route('admin.users.update-role', $admin), ['role' => 'customer'])
            ->assertSessionHasErrors('role');

        $this->assertTrue($admin->fresh()->isAdmin());
    }

    private function addressData(): array
    {
        return [
            'recipient' => 'Test Recipient',
            'phone' => '09171234567',
            'street' => '123 Test Street',
            'barangay' => 'Poblacion',
            'city' => 'Taguig',
            'province' => 'Metro Manila',
            'region' => 'NCR',
            'postal_code' => '1630',
            'is_default' => true,
        ];
    }
}
