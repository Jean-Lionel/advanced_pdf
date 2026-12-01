<?php

namespace Tests\Feature;

use App\Enums\ProcessingStatus;
use App\Enums\ToolStatus;
use App\Enums\UserRole;
use App\Jobs\RunPdfTask;
use App\Models\PdfProcessingTask;
use App\Pdf\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdvancedPdfToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
    }

    public function test_repair_accepts_a_failed_pdf_and_queues_a_new_copy(): void
    {
        $user = $this->user();
        $document = $this->uploadedDocument($user);
        $document->forceFill([
            'status' => ProcessingStatus::Failed,
            'page_count' => null,
            'metadata' => ['pdf' => ['encrypted' => false]],
        ])->save();
        $this->availableTool('repair-pdf');

        $response = $this->actingAs($user)->postJson('/api/pdf/repair', ['document_id' => $document->id])
            ->assertAccepted()
            ->assertJsonPath('data.tool', 'repair-pdf');

        $task = PdfProcessingTask::findOrFail($response->json('data.id'));
        $this->assertSame([$document->id], $task->input_document_ids);
        $this->assertSame(ProcessingStatus::Pending, $task->status);
        Queue::assertPushed(RunPdfTask::class);
    }

    public function test_optimize_queues_an_owned_readable_pdf(): void
    {
        $user = $this->user();
        $document = $this->uploadedDocument($user);
        $document->forceFill(['status' => ProcessingStatus::Uploaded, 'page_count' => 3])->save();
        $this->availableTool('optimize-pdf');

        $this->actingAs($user)->postJson('/api/pdf/optimize', ['document_id' => $document->id])
            ->assertAccepted()
            ->assertJsonPath('data.tool', 'optimize-pdf');

        Queue::assertPushed(RunPdfTask::class);
    }

    public function test_extract_text_reuses_the_existing_text_conversion_pipeline(): void
    {
        $user = $this->user();
        $document = $this->uploadedDocument($user);
        $document->forceFill(['status' => ProcessingStatus::Uploaded, 'page_count' => 3])->save();
        $this->availableTool('extract-text');

        $this->actingAs($user)->postJson('/api/pdf/extract-text', ['document_ids' => [$document->id]])
            ->assertAccepted()
            ->assertJsonPath('data.tool', 'extract-text');

        Queue::assertPushed(RunPdfTask::class);
    }

    public function test_grayscale_and_image_extraction_are_queued_as_pdf_tools(): void
    {
        $user = $this->user();
        $document = $this->uploadedDocument($user);
        $document->forceFill(['status' => ProcessingStatus::Uploaded, 'page_count' => 3])->save();
        $this->mock(ToolRegistry::class, function ($mock) {
            $mock->shouldReceive('exists')->andReturnTrue();
            $mock->shouldReceive('status')->andReturn(ToolStatus::Available);
        });

        $this->actingAs($user)->postJson('/api/pdf/grayscale-pdf', ['document_id' => $document->id])
            ->assertAccepted()->assertJsonPath('data.tool', 'grayscale-pdf');
        $this->actingAs($user)->postJson('/api/pdf/extract-images', ['document_id' => $document->id])
            ->assertAccepted()->assertJsonPath('data.tool', 'extract-images');

        Queue::assertPushed(RunPdfTask::class, 2);
    }

    public function test_batch_queues_a_separate_owned_task_for_each_document(): void
    {
        $user = $this->user();
        $first = $this->uploadedDocument($user, 'first.pdf');
        $second = $this->uploadedDocument($user, 'second.pdf');
        $first->forceFill(['status' => ProcessingStatus::Uploaded, 'page_count' => 3])->save();
        $second->forceFill(['status' => ProcessingStatus::Uploaded, 'page_count' => 3])->save();
        $this->mock(ToolRegistry::class, function ($mock) {
            $mock->shouldReceive('exists')->andReturnTrue();
            $mock->shouldReceive('status')->andReturn(ToolStatus::Available);
        });

        $this->actingAs($user)->postJson('/api/processing/batch', [
            'tool' => 'grayscale-pdf',
            'document_ids' => [$first->id, $second->id],
        ])->assertAccepted()->assertJsonCount(2, 'data');

        $this->assertSame(2, PdfProcessingTask::where('user_id', $user->id)->count());
        Queue::assertPushed(RunPdfTask::class, 2);
    }

    public function test_workflow_steps_create_tasks_linked_to_the_saved_workflow(): void
    {
        $user = $this->user();
        $document = $this->uploadedDocument($user);
        $document->forceFill(['status' => ProcessingStatus::Uploaded, 'page_count' => 3])->save();
        $workflow = $user->workflows()->create(['name' => 'Print preparation', 'is_active' => true]);
        $workflow->steps()->create(['position' => 1, 'tool' => 'grayscale-pdf', 'options' => []]);
        $this->mock(ToolRegistry::class, function ($mock) {
            $mock->shouldReceive('exists')->andReturnTrue();
            $mock->shouldReceive('status')->andReturn(ToolStatus::Available);
        });

        $response = $this->actingAs($user)->postJson("/api/workflows/{$workflow->id}/steps/1/run", [
            'document_id' => $document->id,
        ])->assertAccepted()->assertJsonPath('data.tool', 'grayscale-pdf');

        $this->assertSame($workflow->id, PdfProcessingTask::findOrFail($response->json('data.id'))->workflow_id);
        Queue::assertPushed(RunPdfTask::class);
    }

    public function test_workflows_can_be_created_and_updated_with_supported_steps(): void
    {
        $user = $this->user();
        $this->mock(ToolRegistry::class, function ($mock) {
            $mock->shouldReceive('status')->andReturn(ToolStatus::Available);
        });

        $response = $this->actingAs($user)->postJson('/api/workflows', [
            'name' => 'Prepare',
            'description' => 'Clean up scans',
            'steps' => [['tool' => 'grayscale-pdf']],
        ])->assertCreated()->assertJsonPath('data.steps.0.tool', 'grayscale-pdf');
        $workflowId = $response->json('data.id');

        $this->actingAs($user)->putJson("/api/workflows/{$workflowId}", [
            'name' => 'Prepare and repair',
            'description' => '',
            'is_active' => true,
            'steps' => [['tool' => 'repair-pdf'], ['tool' => 'grayscale-pdf']],
        ])->assertOk()->assertJsonPath('data.name', 'Prepare and repair')
            ->assertJsonCount(2, 'data.steps');
    }

    public function test_admin_can_change_plan_and_grant_an_administrator_role(): void
    {
        $admin = $this->user(attributes: ['role' => UserRole::Admin]);
        $target = $this->user();

        $this->actingAs($admin)->patchJson("/api/admin/users/{$target->id}", [
            'role' => 'admin',
            'plan' => 'premium',
        ])->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.plan.tier', 'premium');
    }

    public function test_admin_routes_are_restricted_and_last_admin_cannot_be_demoted(): void
    {
        $user = $this->user();
        $this->actingAs($user)->getJson('/api/admin')->assertForbidden();

        $user->forceFill(['role' => UserRole::Admin])->save();
        $this->actingAs($user)->getJson('/api/admin')
            ->assertOk()
            ->assertJsonPath('stats.users', 1)
            ->assertJsonPath('users.data.0.role', 'admin')
            ->assertJsonPath('users.meta.total', 1);
        $this->actingAs($user)->patchJson("/api/admin/users/{$user->id}", ['role' => 'user'])
            ->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    private function availableTool(string $slug): void
    {
        $this->mock(ToolRegistry::class, function ($mock) use ($slug) {
            $mock->shouldReceive('exists')->with($slug)->andReturnTrue();
            $mock->shouldReceive('status')->with($slug)->andReturn(ToolStatus::Available);
        });
    }
}
