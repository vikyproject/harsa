<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sponsorship>
 */
class SponsorshipFactory extends Factory
{
    protected $model = Sponsorship::class;

    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'sponsor_id' => Sponsor::factory(),
            'package_name' => fake()->randomElement(['Paket Emas', 'Paket Perak', 'Paket Perunggu']),
            'value' => fake()->numberBetween(1, 20) * 500000,
            'status' => Sponsorship::STATUS_PROSPEK,
            'obligations' => null,
        ];
    }

    public function status(string $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function deal(): static
    {
        return $this->status(Sponsorship::STATUS_DEAL);
    }
}