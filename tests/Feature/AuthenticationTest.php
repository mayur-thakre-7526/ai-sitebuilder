<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_access_registration_page(): void
    {
        $response = $this->get(route('register'));

        $response->assertStatus(200)
            ->assertSee('Create your account');
    }

    public function test_guest_can_access_login_page(): void
    {
        $response = $this->get(route('login'));

        $response->assertStatus(200)
            ->assertSee('Welcome back');
    }

    public function test_user_can_register_successfully(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Asha Verma',
            'email' => '  Asha.Verma@Example.COM  ',
            'password' => 'SecretPass123',
            'password_confirmation' => 'SecretPass123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $this->assertDatabaseHas('users', [
            'name' => 'Asha Verma',
            'email' => 'asha.verma@example.com',
        ]);
    }

    public function test_registration_stores_a_hashed_password(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Rohan Shah',
            'email' => 'rohan@example.com',
            'password' => 'SecretPass123',
            'password_confirmation' => 'SecretPass123',
        ]);

        $user = User::where('email', 'rohan@example.com')->firstOrFail();

        $this->assertNotSame('SecretPass123', $user->password);
        $this->assertTrue(Hash::check('SecretPass123', $user->password));
    }

    public function test_duplicate_email_registration_is_rejected(): void
    {
        User::factory()->create([
            'email' => 'existing@example.com',
        ]);

        $response = $this->from(route('register'))->post(route('register.store'), [
            'name' => 'Another User',
            'email' => 'EXISTING@example.com',
            'password' => 'SecretPass123',
            'password_confirmation' => 'SecretPass123',
        ]);

        $response->assertRedirect(route('register'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_password_confirmation_mismatch_is_rejected(): void
    {
        $response = $this->from(route('register'))->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'mismatch@example.com',
            'password' => 'SecretPass123',
            'password_confirmation' => 'DifferentPass123',
        ]);

        $response->assertRedirect(route('register'))
            ->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', [
            'email' => 'mismatch@example.com',
        ]);
        $this->assertGuest();
    }

    public function test_invalid_registration_data_is_rejected(): void
    {
        $response = $this->from(route('register'))->post(route('register.store'), [
            'name' => '',
            'email' => 'not-an-email',
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);

        $response->assertRedirect(route('register'))
            ->assertSessionHasErrors(['name', 'email', 'password']);
        $this->assertGuest();
    }

    public function test_user_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'maya@example.com',
            'password' => Hash::make('ValidPass123'),
        ]);

        $response = $this->post(route('login.store'), [
            'email' => '  MAYA@EXAMPLE.COM ',
            'password' => 'ValidPass123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_with_invalid_credentials_fails(): void
    {
        User::factory()->create([
            'email' => 'maya@example.com',
            'password' => Hash::make('ValidPass123'),
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => 'maya@example.com',
            'password' => 'WrongPassword',
        ]);

        $response->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_guest_cannot_access_dashboard(): void
    {
        $response = $this->get(route('dashboard'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_authenticated_user_can_access_dashboard(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertStatus(200)
            ->assertSee('My Websites')
            ->assertSee('Create Website');
    }

    public function test_dashboard_displays_the_authenticated_users_name(): void
    {
        $user = User::factory()->create([
            'name' => 'Kavita Deshmukh',
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertStatus(200)
            ->assertSee('Kavita Deshmukh');
    }

    public function test_user_can_log_out(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('home'));
        $this->assertGuest();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_login_rate_limiting_blocks_after_too_many_failed_attempts(): void
    {
        User::factory()->create([
            'email' => 'locked@example.com',
            'password' => Hash::make('ValidPass123'),
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('login'))->post(route('login.store'), [
                'email' => 'locked@example.com',
                'password' => 'WrongPassword',
            ])->assertSessionHasErrors('email');
        }

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => 'locked@example.com',
            'password' => 'ValidPass123',
        ]);

        $response->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString(
            'Too many login attempts',
            session('errors')->first('email')
        );
        $this->assertGuest();
    }

    public function test_authenticated_users_are_redirected_away_from_guest_only_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('login'))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($user)
            ->get(route('register'))
            ->assertRedirect(route('dashboard'));
    }
}
