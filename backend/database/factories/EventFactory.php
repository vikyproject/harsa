<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    protected $model = Event::class;

    public function definition(): array
    {
        $start = fake()->dateTimeBetween('+1 week', '+2 weeks');

        return [
            'name' => fake()->sentence(3),
            'description' => fake()->paragraph(),
            'location' => 'Aula Utama',
            'start_date' => $start->format('Y-m-d'),
            'end_date' => (clone $start)->modify('+2 days')->format('Y-m-d'),
            'status' => Event::STATUS_DRAFT,
            'created_by' => User::factory()->admin(),
        ];
    }

    public function berjalan(): static
    {
        return $this->state(fn () => ['status' => Event::STATUS_BERJALAN]);
    }
}