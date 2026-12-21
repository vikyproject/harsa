<?php

namespace Tests\Feature;

use App\Models\CommitteeMember;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EventTest extends TestCase
{
    use RefreshDatabase;

    /** Membuat event dan menempatkan satu pengguna baru pada jabatan tertentu. */
    private function eventWithMember(string $position, array $eventAttributes = []): array
    {
        $event = Event::factory()->create($eventAttributes);
        $user = User::factory()->create();
        CommitteeMember::factory()->position($position)->create([
            'event_id' => $event->event_id,
            'user_id' => $user->user_id,
        ]);

        return [$event, $user];
    }

    private function payload(User $ketua, array $override = []): array
    {
        return array_merge([
            'name' => 'Turnamen Mobile Legends',
            'description' => 'Antar fakultas',
            'location' => 'Aula Utama',
            'start_date' => '2026-10-18',
            'end_date' => '2026-10-20',
            'ketua_id' => $ketua->user_id,
        ], $override);
    }

    public function test_admin_can_create_an_event_and_appoint_the_ketua(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $ketua = User::factory()->create(['name' => 'Dimas Pratama']);

        $response = $this->postJson('/api/v1/events', $this->payload($ketua))
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.start_date', '2026-10-18')
            ->assertJsonPath('data.ketua.user_id', $ketua->user_id)
            ->assertJsonPath('data.committee_count', 1);

        $this->assertDatabaseHas('committee_members', [
            'event_id' => $response->json('data.event_id'),
            'user_id' => $ketua->user_id,
            'position' => 'ketua',
        ]);
    }

    public function test_only_admin_can_create_events(): void
    {
        [, $ketua] = $this->eventWithMember('ketua');
        Sanctum::actingAs($ketua);

        $this->postJson('/api/v1/events', $this->payload($ketua))->assertForbidden();
    }

    public function test_create_event_is_validated(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $ketua = User::factory()->create();

        $this->postJson('/api/v1/events', $this->payload($ketua, ['end_date' => '2026-10-10']))
            ->assertStatus(422)->assertJsonValidationErrors('end_date');

        $withoutKetua = $this->payload($ketua);
        unset($withoutKetua['ketua_id']);
        $this->postJson('/api/v1/events', $withoutKetua)
            ->assertStatus(422)->assertJsonValidationErrors('ketua_id');

        $inactive = User::factory()->inactive()->create();
        $this->postJson('/api/v1/events', $this->payload($inactive))
            ->assertStatus(422)->assertJsonValidationErrors('ketua_id');

        $this->assertDatabaseCount('events', 0);
    }

    public function test_member_sees_only_their_events_while_admin_sees_all(): void
    {
        [$mine, $user] = $this->eventWithMember('anggota');
        Event::factory()->create(); // event lain, bukan milik pengguna ini

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.event_id', $mine->event_id)
            ->assertJsonPath('data.0.my_position', 'anggota');

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson('/api/v1/events')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_events_can_be_filtered(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        Event::factory()->create(['name' => 'Turnamen Futsal', 'start_date' => '2026-10-18', 'end_date' => '2026-10-19', 'status' => 'berjalan']);
        Event::factory()->create(['name' => 'Seminar Karier', 'start_date' => '2027-01-10', 'end_date' => '2027-01-10', 'status' => 'draft']);

        $this->getJson('/api/v1/events?status=berjalan')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/events?q=Seminar')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/events?year=2027')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/events?year=2026&status=berjalan&q=Futsal')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/events?year=2028')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_deleted_events_are_not_listed(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $event = Event::factory()->create();
        $event->delete();

        $this->getJson('/api/v1/events')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/events/{$event->event_id}")->assertNotFound();
    }

    public function test_members_and_admin_can_view_an_event_but_outsiders_cannot(): void
    {
        [$event, $member] = $this->eventWithMember('anggota');

        Sanctum::actingAs($member);
        $this->getJson("/api/v1/events/{$event->event_id}")->assertOk()->assertJsonPath('data.name', $event->name);

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson("/api/v1/events/{$event->event_id}")->assertOk();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/events/{$event->event_id}")->assertForbidden();
    }

    public function test_ketua_and_koordinator_can_update_but_others_cannot(): void
    {
        foreach (['ketua', 'koordinator'] as $position) {
            [$event, $user] = $this->eventWithMember($position);
            Sanctum::actingAs($user);

            $this->putJson("/api/v1/events/{$event->event_id}", ['name' => "Diubah oleh {$position}"])
                ->assertOk()
                ->assertJsonPath('data.name', "Diubah oleh {$position}");
        }

        foreach (['sekretaris', 'bendahara', 'anggota'] as $position) {
            [$event, $user] = $this->eventWithMember($position);
            Sanctum::actingAs($user);

            $this->putJson("/api/v1/events/{$event->event_id}", ['name' => 'Dibajak'])->assertForbidden();
        }

        $event = Event::factory()->create();
        Sanctum::actingAs(User::factory()->create()); // bukan panitia sama sekali
        $this->putJson("/api/v1/events/{$event->event_id}", ['name' => 'Dibajak'])->assertForbidden();
    }

    public function test_update_rejects_an_end_date_before_the_stored_start_date(): void
    {
        [$event, $ketua] = $this->eventWithMember('ketua', ['start_date' => '2026-10-18', 'end_date' => '2026-10-20']);
        Sanctum::actingAs($ketua);

        $this->putJson("/api/v1/events/{$event->event_id}", ['end_date' => '2026-10-01'])
            ->assertStatus(422)->assertJsonValidationErrors('end_date');

        $this->putJson("/api/v1/events/{$event->event_id}", ['end_date' => '2026-10-25'])
            ->assertOk()->assertJsonPath('data.end_date', '2026-10-25');
    }

    public function test_ketua_can_change_status_and_invalid_status_is_rejected(): void
    {
        [$event, $ketua] = $this->eventWithMember('ketua');
        Sanctum::actingAs($ketua);

        $this->patchJson("/api/v1/events/{$event->event_id}/status", ['status' => 'berjalan'])
            ->assertOk()->assertJsonPath('data.status', 'berjalan');

        $this->patchJson("/api/v1/events/{$event->event_id}/status", ['status' => 'salah'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
    }

    public function test_anggota_cannot_change_status(): void
    {
        [$event, $user] = $this->eventWithMember('anggota');
        Sanctum::actingAs($user);

        $this->patchJson("/api/v1/events/{$event->event_id}/status", ['status' => 'selesai'])->assertForbidden();
        $this->assertSame('draft', $event->fresh()->status);
    }

    public function test_only_admin_can_delete_an_event(): void
    {
        [$event, $ketua] = $this->eventWithMember('ketua');

        Sanctum::actingAs($ketua);
        $this->deleteJson("/api/v1/events/{$event->event_id}")->assertForbidden();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->deleteJson("/api/v1/events/{$event->event_id}")->assertOk();

        $this->assertSoftDeleted('events', ['event_id' => $event->event_id]);
    }
}