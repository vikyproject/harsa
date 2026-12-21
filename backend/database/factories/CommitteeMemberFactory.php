<?php

namespace Database\Factories;

use App\Models\CommitteeMember;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommitteeMember>
 */
class CommitteeMemberFactory extends Factory
{
    protected $model = CommitteeMember::class;

    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'user_id' => User::factory(),
            'division' => null,
            'position' => CommitteeMember::POSITION_ANGGOTA,
        ];
    }

    public function position(string $position): static
    {
        return $this->state(fn () => ['position' => $position]);
    }
}