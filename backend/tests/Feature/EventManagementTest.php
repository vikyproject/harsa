<?php

namespace Tests\Feature;

use App\Models\CommitteeMember;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EventManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_list_an_event(): void
    {
        $admin = User::factory()->admin()->create();
        $ketua = User::factory()->create(['name' => 'Uji Ketua']);
        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/events', [
            'name' => 'Event Uji',
            'start_date' => '2026-10-18',
            'end_date' => '2026-10-20',
            'ketua_id' => $ketua->user_id,
        ])->assertCreated()
            ->assertJsonPath('data.status', Event::STATUS_DRAFT)
            ->assertJsonPath('data.ketua.user_id', $ketua->user_id)
            ->assertJsonPath('data.ketua.name', 'Uji Ketua')
            ->assertJsonPath('data.committee_count', 1);

        $this->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ketua.name', 'Uji Ketua');
    }

    public function test_event_create_rejects_invalid_dates_and_missing_or_unknown_chair(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);
        $payload = [
            'name' => 'Event Uji',
            'start_date' => '2026-10-20',
            'end_date' => '2026-10-18',
            'ketua_id' => User::factory()->create()->user_id,
        ];

        $this->postJson('/api/v1/events', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');

        $payload['end_date'] = '2026-10-22';
        unset($payload['ketua_id']);
        $this->postJson('/api/v1/events', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ketua_id');

        $payload['ketua_id'] = 999999;
        $this->postJson('/api/v1/events', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ketua_id');
    }

    public function test_only_admin_or_event_committee_can_view_event(): void
    {
        $admin = User::factory()->admin()->create();
        $ketua = User::factory()->create();
        $outsider = User::factory()->create();
        $event = Event::factory()->create();
        $event->committeeMembers()->create([
            'user_id' => $ketua->user_id,
            'position' => CommitteeMember::POSITION_KETUA,
        ]);

        Sanctum::actingAs($ketua);
        $this->getJson("/api/v1/events/{$event->event_id}")
            ->assertOk()
            ->assertJsonPath('data.ketua.user_id', $ketua->user_id);

        Sanctum::actingAs($outsider);
        $this->getJson("/api/v1/events/{$event->event_id}")->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/events/{$event->event_id}")->assertOk();
    }

    public function test_committee_manager_can_patch_event_and_update_status(): void
    {
        $manager = User::factory()->create();
        $event = Event::factory()->create();
        $event->committeeMembers()->create([
            'user_id' => $manager->user_id,
            'position' => CommitteeMember::POSITION_KETUA,
        ]);
        Sanctum::actingAs($manager);

        $this->patchJson("/api/v1/events/{$event->event_id}", ['name' => 'Nama Baru'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nama Baru');

        $this->patchJson("/api/v1/events/{$event->event_id}/status", ['status' => Event::STATUS_BERJALAN])
            ->assertOk()
            ->assertJsonPath('data.status', Event::STATUS_BERJALAN);

        $this->patchJson("/api/v1/events/{$event->event_id}/status", ['status' => 'status-salah'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_non_manager_cannot_change_or_delete_an_event(): void
    {
        $member = User::factory()->create();
        $event = Event::factory()->create();
        $event->committeeMembers()->create([
            'user_id' => $member->user_id,
            'position' => CommitteeMember::POSITION_ANGGOTA,
        ]);
        Sanctum::actingAs($member);

        $this->patchJson("/api/v1/events/{$event->event_id}", ['name' => 'Tidak boleh'])
            ->assertForbidden();
        $this->patchJson("/api/v1/events/{$event->event_id}/status", ['status' => Event::STATUS_BERJALAN])
            ->assertForbidden();
        $this->deleteJson("/api/v1/events/{$event->event_id}")->assertForbidden();
    }

    public function test_admin_can_delete_an_event_and_deleted_event_is_not_found(): void
    {
        $admin = User::factory()->admin()->create();
        $event = Event::factory()->create();
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/v1/events/{$event->event_id}")->assertOk();
        $this->getJson("/api/v1/events/{$event->event_id}")->assertNotFound();
    }
}
