<?php

namespace Tests\Feature;

use App\Models\CommitteeMember;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EventStatusCountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_counts_ignore_the_status_filter(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        Event::factory()->count(2)->create(['status' => 'draft']);
        Event::factory()->berjalan()->create();

        $this->getJson('/api/v1/events?status=berjalan')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('status_counts', ['semua' => 3, 'draft' => 2, 'berjalan' => 1, 'selesai' => 0, 'dibatalkan' => 0]);
    }

    public function test_counts_only_include_events_the_user_follows(): void
    {
        $member = User::factory()->create();
        $mine = Event::factory()->berjalan()->create();
        CommitteeMember::factory()->create(['event_id' => $mine->event_id, 'user_id' => $member->user_id]);
        Event::factory()->count(3)->create();

        Sanctum::actingAs($member);

        $this->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonPath('status_counts.semua', 1)
            ->assertJsonPath('status_counts.berjalan', 1);
    }
}