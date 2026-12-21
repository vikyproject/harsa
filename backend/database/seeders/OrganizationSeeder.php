<?php

namespace Database\Seeders;

use App\Models\Organization;
use Illuminate\Database\Seeder;

class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        // Sistem single-organisasi: hanya satu baris
        Organization::query()->firstOrCreate([], [
            'name' => 'Nama Organisasi',
            'description' => null,
            'contact_email' => null,
        ]);
    }
}