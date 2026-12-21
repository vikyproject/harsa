<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrganizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Organization::create(['name' => 'UKM Fotografi']);
    }

    public function test_any_logged_in_user_can_view_the_organization(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/organization')
            ->assertOk()
            ->assertJsonPath('data.name', 'UKM Fotografi');
    }

    public function test_guest_cannot_view_the_organization(): void
    {
        $this->getJson('/api/v1/organization')->assertUnauthorized();
    }

    public function test_admin_can_update_the_organization(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson('/api/v1/organization', [
            'name' => 'UKM Fotografi Kampus',
            'description' => 'Unit kegiatan mahasiswa bidang fotografi.',
            'contact_email' => 'ukm.fotografi@kampus.test',
        ])->assertOk()->assertJsonPath('data.name', 'UKM Fotografi Kampus');

        $this->assertDatabaseHas('organization', ['name' => 'UKM Fotografi Kampus']);
    }

    public function test_member_cannot_update_the_organization(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putJson('/api/v1/organization', ['name' => 'Diubah'])->assertForbidden();
    }

    public function test_admin_can_upload_a_logo(): void
    {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->admin()->create());

        $response = $this->postJson('/api/v1/organization/logo', [
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ])->assertOk();

        $this->assertNotNull($response->json('data.logo_url'));
        $this->assertTrue(Storage::disk('public')->exists(Organization::current()->logo_path));
    }

    public function test_logo_must_be_an_image(): void
    {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/v1/organization/logo', [
            'logo' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
        ])->assertStatus(422)->assertJsonValidationErrors('logo');
    }
}