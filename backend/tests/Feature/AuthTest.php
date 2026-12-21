<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_and_receive_a_token(): void
    {
        User::factory()->create(['email' => 'rani@kampus.test', 'password' => 'secret123']);

        $this->postJson('/api/v1/auth/login', ['email' => 'rani@kampus.test', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['token', 'token_type', 'user' => ['user_id', 'name', 'email', 'role', 'is_active']]]);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create(['email' => 'rani@kampus.test', 'password' => 'secret123']);

        $this->postJson('/api/v1/auth/login', ['email' => 'rani@kampus.test', 'password' => 'salah'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->inactive()->create(['email' => 'gilang@kampus.test', 'password' => 'secret123']);

        $this->postJson('/api/v1/auth/login', ['email' => 'gilang@kampus.test', 'password' => 'secret123'])
            ->assertForbidden();
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_me_returns_the_authenticated_user(): void
    {
        $user = User::factory()->create(['email' => 'rani@kampus.test']);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'rani@kampus.test')
            ->assertJsonPath('data.user_id', $user->user_id);
    }

    public function test_logout_deletes_the_current_token(): void
    {
        User::factory()->create(['email' => 'rani@kampus.test', 'password' => 'secret123']);

        $token = $this->postJson('/api/v1/auth/login', ['email' => 'rani@kampus.test', 'password' => 'secret123'])
            ->json('data.token');

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_user_can_change_password(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'secret123',
            'password' => 'newsecret456',
            'password_confirmation' => 'newsecret456',
        ])->assertOk();

        $this->assertTrue(Hash::check('newsecret456', $user->fresh()->password));
    }

    public function test_change_password_requires_the_correct_current_password(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'bukan-sandi-lama',
            'password' => 'newsecret456',
            'password_confirmation' => 'newsecret456',
        ])->assertStatus(422)->assertJsonValidationErrors('current_password');
    }
}