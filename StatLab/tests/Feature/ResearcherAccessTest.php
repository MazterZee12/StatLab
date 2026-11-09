<?php

namespace Tests\Feature;

use App\Models\Dataset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResearcherAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_page_is_not_available(): void
    {
        $this->get('/register')->assertNotFound();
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
