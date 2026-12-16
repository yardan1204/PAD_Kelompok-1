<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsernameLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_wrong_password_shows_only_the_login_popup_and_marks_both_inputs(): void
    {
        $account = User::factory()->create(['email' => 'sample@campus.test']);
        $page = $this->followingRedirects()->from(route('login'))
            ->post(route('login.store'), ['username' => 'sample', 'password' => 'wrong-password'])
            ->assertOk()->assertSee('Login failed')->assertSee('Please check your username and password.')
            ->assertSee("confirmButtonText: 'OK'", false)->assertDontSee('Permintaan tidak dapat diproses.')
            ->assertDontSee('isian perlu diperbaiki');
        $this->assertSame(2, substr_count($page->getContent(), 'aria-invalid="true"'));
        $this->actingAs($account)->post(route('logout'))->assertRedirect(route('login'))->assertSessionMissing('success');
    }

    public function test_existing_account_can_use_its_username_with_literal_underscores(): void
    {
        $admin = User::factory()->create(['email' => 'lab_admin@campus.test', 'role' => User::ROLE_ADMIN]);
        User::factory()->create(['email' => 'labXadmin@campus.test']);

        $this->post(route('login.store'), ['username' => 'LAB_ADMIN', 'password' => 'password'])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_json_login_retries_in_place_and_preserves_the_intended_url(): void
    {
        $admin = User::factory()->create(['email' => 'async_admin@campus.test', 'role' => User::ROLE_ADMIN]);
        $intended = route('dashboard');
        $this->withSession(['url.intended' => $intended]);

        $this->postJson(route('login.store'), ['username' => 'async_admin', 'password' => 'incorrect'])
            ->assertUnprocessable()
            ->assertJsonPath('invalid_credentials', true)
            ->assertJsonPath('message', 'Please check your username and password.');
        $this->assertGuest();

        $this->postJson(route('login.store'), ['username' => 'async_admin', 'password' => 'password'])
            ->assertOk()->assertJsonPath('redirect', $intended)
            ->assertSessionMissing('url.intended');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_json_login_keeps_the_rate_limit_without_a_redirect(): void
    {
        $credentials = ['username' => 'limited_async', 'password' => 'incorrect'];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(route('login.store'), $credentials)->assertUnprocessable();
        }

        $this->postJson(route('login.store'), $credentials)
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('message', 'Terlalu banyak percobaan login. Coba lagi dalam 1 menit.');
    }

    public function test_shared_username_requires_a_full_account_identifier(): void
    {
        $admin = User::factory()->create(['email' => 'admin@fri.test', 'role' => User::ROLE_ADMIN]);
        User::factory()->create(['email' => 'admin@other.test']);

        $this->post(route('login.store'), ['username' => 'admin', 'password' => 'password'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->post(route('login.store'), ['username' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($admin);
    }
}
