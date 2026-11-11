<?php

namespace Tests\Feature;

use App\Models\Dataset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResearcherAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_page_is_available_to_guests(): void
    {
        $this->get('/register')->assertOk()->assertSee('Buat akun baru');
    }

    public function test_guest_can_register_as_researcher_and_is_logged_in(): void
    {
        $this->post('/register', [
            'name' => 'Peneliti Baru',
            'email' => 'baru@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertRedirect(route('dashboard'));

        $user = User::where('email', 'baru@example.com')->firstOrFail();
        $this->assertTrue($user->isResearcher());
        $this->assertAuthenticatedAs($user);
    }

    public function test_registration_rejects_duplicate_email_and_mismatched_password(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $this->post('/register', [
            'name' => 'Duplikat',
            'email' => 'ada@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'beda12345',
        ])->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
    }

    public function test_logged_in_user_cannot_open_registration_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/register')
            ->assertRedirect();
    }

    public function test_researcher_cannot_view_or_delete_another_researchers_dataset(): void
    {
        $owner = User::factory()->create();
        $otherResearcher = User::factory()->create();
        $dataset = $this->createDataset($otherResearcher);

        $this->actingAs($owner)
            ->get(route('datasets.show', $dataset))
            ->assertForbidden();

        $this->actingAs($owner)
            ->delete(route('datasets.destroy', $dataset))
            ->assertForbidden();

        $this->assertDatabaseHas('datasets', ['id' => $dataset->id]);
    }

    public function test_researcher_can_open_dashboard_and_their_dataset_list(): void
    {
        $researcher = User::factory()->create();

        $this->actingAs($researcher)
            ->get(route('dashboard'))
            ->assertOk();

        $this->actingAs($researcher)
            ->get(route('datasets.index'))
            ->assertOk()
            ->assertSee('Belum ada dataset');
    }

    public function test_guest_is_redirected_to_login_from_dataset_page(): void
    {
        $owner = User::factory()->create();
        $dataset = $this->createDataset($owner);

        $this->get(route('datasets.show', $dataset))
            ->assertRedirect(route('login'));
    }

    private function createDataset(User $owner): Dataset
    {
        return Dataset::create([
            'user_id' => $owner->id,
            'name' => 'Dataset '.$owner->id,
            'original_filename' => 'data.csv',
            'stored_path' => 'datasets/'.$owner->id.'/data.csv',
            'file_format' => 'csv',
            'file_size' => 100,
            'total_rows' => 2,
            'total_columns' => 1,
            'status' => 'uploaded',
        ]);
    }
}
