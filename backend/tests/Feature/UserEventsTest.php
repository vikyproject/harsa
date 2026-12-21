<?php

namespace Tests\Feature;

use App\Models\CommitteeMember;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserEventsTest extends TestCase
{
    use RefreshDatabase;

    private function join(User $user, string $position, ?Event $event = null): Event
    {
        $event ??= Event::factory()->create();
        CommitteeMember::factory()->position($position)->create([
            'event_id' => $event->event_id,
            'user_id' => $user->user_id,
        ]);

        return $event;
    }

    public function test_login_and_me_include_memberships(): void
    {
        $user = User::factory()->create(['email' => 'dimas@kampus.test', 'password' => 'secret123']);
        $event = $this->join($user, 'ketua');

        $this->postJson('/api/v1/auth/login', ['email' => 'dimas@kampus.test', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('data.user.memberships.0.position', 'ketua')
            ->assertJsonPath('data.user.memberships.0.event_id', $event->event_id);

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonCount(1, 'data.memberships')
            ->assertJsonPath('data.memberships.0.event_name', $event->name);
    }

    public function test_user_without_committee_roles_has_no_memberships(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonCount(0, 'data.memberships');
    }

    public function test_user_list_counts_the_events_each_user_follows(): void
    {
        $busy = User::factory()->create(['name' => 'Sibuk']);
        $idle = User::factory()->create(['name' => 'Santai']);
        $this->join($busy, 'anggota');
        $this->join($busy, 'anggota');

        Sanctum::actingAs(User::factory()->admin()->create());

        $users = collect($this->getJson('/api/v1/users')->assertOk()->json('data'));

        $this->assertSame(2, $users->firstWhere('user_id', $busy->user_id)['events_count']);
        $this->assertSame(0, $users->firstWhere('user_id', $idle->user_id)['events_count']);
    }

    public function test_deleted_events_are_not_counted_or_listed_as_memberships(): void
    {
        $user = User::factory()->create();
        $event = $this->join($user, 'ketua');
        $event->delete();

        Sanctum::actingAs(User::factory()->admin()->create());
        $users = collect($this->getJson('/api/v1/users')->json('data'));
        $this->assertSame(0, $users->firstWhere('user_id', $user->user_id)['events_count']);

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonCount(0, 'data.memberships');
    }

    public function test_ketua_can_use_user_options_but_not_the_user_list(): void
    {
        $ketua = User::factory()->create();
        $this->join($ketua, 'ketua');
        Sanctum::actingAs($ketua);

        $this->getJson('/api/v1/users/options')->assertOk()->assertJsonStructure(['data' => [['user_id', 'name', 'email']]]);
        $this->getJson('/api/v1/users')->assertForbidden();
    }

    public function test_koordinator_can_use_user_options(): void
    {
        $koordinator = User::factory()->create();
        $this->join($koordinator, 'koordinator');
        Sanctum::actingAs($koordinator);

        $this->getJson('/api/v1/users/options')->assertOk();
    }

    public function test_plain_members_cannot_use_user_options(): void
    {
        $member = User::factory()->create();
        $this->join($member, 'anggota');
        Sanctum::actingAs($member);

        $this->getJson('/api/v1/users/options')->assertForbidden();

        Sanctum::actingAs(User::factory()->create()); // bukan panitia sama sekali
        $this->getJson('/api/v1/users/options')->assertForbidden();
    }
}