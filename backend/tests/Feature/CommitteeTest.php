<?php

namespace Tests\Feature;

use App\Models\CommitteeMember;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommitteeTest extends TestCase
{
    use RefreshDatabase;

    /** Menambahkan pengguna ke panitia sebuah event, lalu mengembalikan baris panitianya. */
    private function join(Event $event, string $position, array $userAttributes = [], ?string $division = null): CommitteeMember
    {
        $user = User::factory()->create($userAttributes);

        return CommitteeMember::factory()->position($position)->create([
            'event_id' => $event->event_id,
            'user_id' => $user->user_id,
            'division' => $division,
        ]);
    }

    private function url(Event $event, ?CommitteeMember $member = null): string
    {
        return "/api/v1/events/{$event->event_id}/committee".($member ? "/{$member->committee_member_id}" : '');
    }

    public function test_members_and_admin_can_list_the_committee_but_outsiders_cannot(): void
    {
        $event = Event::factory()->create();
        $member = $this->join($event, 'anggota');

        Sanctum::actingAs($member->user);
        $this->getJson($this->url($event))->assertOk();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson($this->url($event))->assertOk();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson($this->url($event))->assertForbidden();
    }

    public function test_committee_is_ordered_by_position_and_lists_the_divisions(): void
    {
        $event = Event::factory()->create();
        $this->join($event, 'anggota', ['name' => 'Aldi'], 'Humas');
        $this->join($event, 'koordinator', ['name' => 'Bima'], 'Acara');
        $this->join($event, 'ketua', ['name' => 'Zahra']);

        Sanctum::actingAs(User::factory()->admin()->create());

        $response = $this->getJson($this->url($event))->assertOk();

        $this->assertSame(['ketua', 'koordinator', 'anggota'], $response->json('data.*.position'));
        $response->assertJsonPath('divisions', ['Acara', 'Humas'])->assertJsonPath('meta.total', 3);
    }

    public function test_committee_can_be_searched_and_filtered_by_division(): void
    {
        $event = Event::factory()->create();
        $this->join($event, 'anggota', ['name' => 'Nadia Putri'], 'Sponsorship');
        $this->join($event, 'anggota', ['name' => 'Rafi Maulana'], 'Acara');

        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson($this->url($event).'?q=Nadia')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->url($event).'?division=Acara')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->url($event).'?q=Nadia&division=Acara')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_ketua_can_add_a_member(): void
    {
        $event = Event::factory()->create();
        $ketua = $this->join($event, 'ketua');
        $newcomer = User::factory()->create();

        Sanctum::actingAs($ketua->user);

        $this->postJson($this->url($event), ['user_id' => $newcomer->user_id, 'position' => 'bendahara', 'division' => 'Keuangan'])
            ->assertCreated()
            ->assertJsonPath('data.position', 'bendahara')
            ->assertJsonPath('data.user.user_id', $newcomer->user_id);

        $this->assertDatabaseHas('committee_members', [
            'event_id' => $event->event_id,
            'user_id' => $newcomer->user_id,
            'division' => 'Keuangan',
        ]);
    }

    public function test_adding_a_member_is_validated(): void
    {
        $event = Event::factory()->create();
        $existing = $this->join($event, 'anggota');
        $inactive = User::factory()->inactive()->create();
        $fresh = User::factory()->create();

        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson($this->url($event), ['user_id' => $existing->user_id, 'position' => 'anggota'])
            ->assertStatus(422)->assertJsonValidationErrors('user_id');

        $this->postJson($this->url($event), ['user_id' => $inactive->user_id, 'position' => 'anggota'])
            ->assertStatus(422)->assertJsonValidationErrors('user_id');

        $this->postJson($this->url($event), ['user_id' => $fresh->user_id, 'position' => 'bos'])
            ->assertStatus(422)->assertJsonValidationErrors('position');

        $this->postJson($this->url($event), ['position' => 'anggota'])
            ->assertStatus(422)->assertJsonValidationErrors('user_id');
    }

    public function test_only_admin_can_appoint_a_ketua(): void
    {
        $event = Event::factory()->create();
        $koordinator = $this->join($event, 'koordinator');
        $candidate = User::factory()->create();

        Sanctum::actingAs($koordinator->user);
        $this->postJson($this->url($event), ['user_id' => $candidate->user_id, 'position' => 'ketua'])->assertForbidden();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->postJson($this->url($event), ['user_id' => $candidate->user_id, 'position' => 'ketua'])->assertCreated();
    }

    public function test_an_event_cannot_have_two_ketua(): void
    {
        $event = Event::factory()->create();
        $this->join($event, 'ketua');
        $candidate = User::factory()->create();

        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson($this->url($event), ['user_id' => $candidate->user_id, 'position' => 'ketua'])
            ->assertStatus(422)->assertJsonValidationErrors('position');

        $this->assertSame(1, $event->committeeMembers()->where('position', 'ketua')->count());
    }

    public function test_koordinator_can_manage_members_but_not_the_ketua(): void
    {
        $event = Event::factory()->create();
        $ketua = $this->join($event, 'ketua');
        $koordinator = $this->join($event, 'koordinator');
        $anggota = $this->join($event, 'anggota');
        $newcomer = User::factory()->create();

        Sanctum::actingAs($koordinator->user);

        $this->postJson($this->url($event), ['user_id' => $newcomer->user_id, 'position' => 'sekretaris'])->assertCreated();
        $this->putJson($this->url($event, $anggota), ['division' => 'Acara'])->assertOk();

        $this->putJson($this->url($event, $anggota), ['position' => 'ketua'])->assertForbidden();
        $this->putJson($this->url($event, $ketua), ['position' => 'anggota'])->assertForbidden();
        $this->deleteJson($this->url($event, $ketua))->assertForbidden();

        $this->assertSame('ketua', $ketua->fresh()->position);
    }

    public function test_anggota_cannot_manage_the_committee(): void
    {
        $event = Event::factory()->create();
        $anggota = $this->join($event, 'anggota');
        $other = $this->join($event, 'anggota');
        $newcomer = User::factory()->create();

        Sanctum::actingAs($anggota->user);

        $this->postJson($this->url($event), ['user_id' => $newcomer->user_id, 'position' => 'anggota'])->assertForbidden();
        $this->putJson($this->url($event, $other), ['position' => 'bendahara'])->assertForbidden();
        $this->deleteJson($this->url($event, $other))->assertForbidden();
    }

    public function test_ketua_can_update_the_division_and_position_of_a_member(): void
    {
        $event = Event::factory()->create();
        $ketua = $this->join($event, 'ketua');
        $member = $this->join($event, 'anggota');

        Sanctum::actingAs($ketua->user);

        $this->putJson($this->url($event, $member), ['division' => 'Humas'])
            ->assertOk()->assertJsonPath('data.division', 'Humas');

        $this->putJson($this->url($event, $member), ['position' => 'bendahara'])
            ->assertOk()->assertJsonPath('data.position', 'bendahara');
    }

    public function test_admin_can_replace_the_ketua(): void
    {
        $event = Event::factory()->create();
        $oldKetua = $this->join($event, 'ketua');
        $successor = $this->join($event, 'koordinator');

        Sanctum::actingAs(User::factory()->admin()->create());

        // Menunjuk ketua baru sebelum yang lama diturunkan ditolak
        $this->putJson($this->url($event, $successor), ['position' => 'ketua'])->assertStatus(422);

        $this->putJson($this->url($event, $oldKetua), ['position' => 'koordinator'])->assertOk();
        $this->putJson($this->url($event, $successor), ['position' => 'ketua'])->assertOk();

        $this->getJson("/api/v1/events/{$event->event_id}")
            ->assertOk()
            ->assertJsonPath('data.ketua.user_id', $successor->user_id);
    }

    public function test_ketua_can_remove_a_member(): void
    {
        $event = Event::factory()->create();
        $ketua = $this->join($event, 'ketua');
        $member = $this->join($event, 'anggota');

        Sanctum::actingAs($ketua->user);

        $this->deleteJson($this->url($event, $member))->assertOk();

        $this->assertDatabaseMissing('committee_members', ['committee_member_id' => $member->committee_member_id]);
    }

    public function test_a_member_of_another_event_cannot_be_reached_through_the_wrong_event(): void
    {
        $eventA = Event::factory()->create();
        $eventB = Event::factory()->create();
        $memberOfA = $this->join($eventA, 'anggota');

        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson($this->url($eventB, $memberOfA), ['division' => 'X'])->assertNotFound();
        $this->deleteJson($this->url($eventB, $memberOfA))->assertNotFound();
        $this->assertDatabaseHas('committee_members', ['committee_member_id' => $memberOfA->committee_member_id]);
    }
}