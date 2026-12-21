<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_guest_cannot_list_users(): void
    {
        $this->getJson('/api/v1/users')->assertUnauthorized();
    }

    public function test_member_cannot_access_user_management(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/users')->assertForbidden();
        $this->postJson('/api/v1/users', [])->assertForbidden();
    }

    public function test_admin_can_list_users_with_filters(): void
    {
        $this->actingAsAdmin();
        User::factory()->count(2)->create();
        User::factory()->inactive()->create(['name' => 'Gilang Ramadhan']);

        $this->getJson('/api/v1/users')->assertOk()->assertJsonCount(4, 'data');
        $this->getJson('/api/v1/users?role=admin')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/users?status=nonaktif')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/users?q=Gilang')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_admin_can_create_a_user(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/v1/users', [
            'name' => 'Dimas Pratama',
            'email' => 'dimas@kampus.test',
            'password' => 'secret123',
            'role' => 'anggota',
        ])->assertCreated()->assertJsonPath('data.email', 'dimas@kampus.test');

        $user = User::where('email', 'dimas@kampus.test')->first();
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('secret123', $user->password));
        $this->assertTrue($user->is_active);
    }

    public function test_email_must_be_unique(): void
    {
        $this->actingAsAdmin();
        User::factory()->create(['email' => 'dimas@kampus.test']);

        $this->postJson('/api/v1/users', [
            'name' => 'Dimas Lain',
            'email' => 'dimas@kampus.test',
            'password' => 'secret123',
            'role' => 'anggota',
        ])->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_admin_can_update_another_user(): void
    {
        $this->actingAsAdmin();
        $target = User::factory()->create(['name' => 'Lama']);

        $this->putJson("/api/v1/users/{$target->user_id}", ['name' => 'Baru', 'role' => 'admin'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Baru')
            ->assertJsonPath('data.role', 'admin');
    }

    public function test_admin_can_reset_a_password_and_revoke_tokens(): void
    {
        $this->actingAsAdmin();
        $target = User::factory()->create(['password' => 'lama12345']);
        $target->createToken('web');

        $this->putJson("/api/v1/users/{$target->user_id}", ['password' => 'baru123456'])->assertOk();

        $this->assertTrue(Hash::check('baru123456', $target->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_admin_cannot_change_own_role_or_deactivate_self(): void
    {
        $admin = $this->actingAsAdmin();

        $this->putJson("/api/v1/users/{$admin->user_id}", ['role' => 'anggota'])->assertStatus(422);
        $this->patchJson("/api/v1/users/{$admin->user_id}/status", ['is_active' => false])->assertStatus(422);
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_deactivating_a_user_revokes_their_tokens(): void
    {
        $this->actingAsAdmin();
        $target = User::factory()->create();
        $target->createToken('web');

        $this->patchJson("/api/v1/users/{$target->user_id}/status", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_options_only_lists_active_users(): void
    {
        $this->actingAsAdmin();
        User::factory()->create(['name' => 'Aktif']);
        User::factory()->inactive()->create(['name' => 'Nonaktif']);

        $this->getJson('/api/v1/users/options')
            ->assertOk()
            ->assertJsonCount(2, 'data') // admin yang sedang login + satu pengguna aktif
            ->assertJsonMissing(['name' => 'Nonaktif']);
    }
}