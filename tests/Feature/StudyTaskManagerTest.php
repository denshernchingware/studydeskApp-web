<?php

use App\Actions\Telegram\BuildStudyAdvisorContext;
use App\Ai\Agents\StudyAdvisor;
use App\Ai\Agents\WebStudyAdvisor;
use App\Enums\StudyTaskPriority;
use App\Filament\Pages\TaskManager;
use App\Models\Semester;
use App\Models\StudyTask;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('adds and edits tasks and moves them between the two lanes', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    $this->get(TaskManager::getUrl())->assertOk()->assertSee('To do')->assertSee('Done');
    $page = Livewire::test(TaskManager::class)
        ->callAction('addTask')->assertHasFormErrors(['title', 'due_at']);
    expect(StudyTask::count())->toBe(0);

    $page->fillForm([
        'title' => 'Review break-even questions', 'due_at' => '2026-12-18 18:00:00',
        'priority' => StudyTaskPriority::ImportantNotUrgent->value,
    ])->callMountedAction()->assertHasNoFormErrors()->assertSee('Review break-even questions');

    $task = $user->studyTasks()->sole();
    expect($task->priority)->toBe(StudyTaskPriority::ImportantNotUrgent)
        ->and($task->due_at->format('Y-m-d H:i'))->toBe('2026-12-18 18:00');
    $page->call('startEditing', $task->id)->assertActionMounted('editTask')
        ->fillForm(['priority' => StudyTaskPriority::ImportantUrgent->value])->callMountedAction()->assertHasNoFormErrors()
        ->call('completeTask', $task->id)->assertSeeHtml('wire:key="done-task-'.$task->id.'"')
        ->assertDontSeeHtml('wire:key="todo-task-'.$task->id.'"');
    expect($task->fresh()->priority)->toBe(StudyTaskPriority::ImportantUrgent)
        ->and($task->fresh()->completed_at)->not->toBeNull();
    $page->call('reopenTask', $task->id)->assertSeeHtml('wire:key="todo-task-'.$task->id.'"');
    expect($task->fresh()->completed_at)->toBeNull();
});

it('orders tasks by quadrant then due date and refuses to move another students task', function (): void {
    $user = User::factory()->create();
    $other = StudyTask::factory()->create(['title' => 'Other student task']);
    foreach ([
        ['Do last sample', StudyTaskPriority::NotImportantNotUrgent, '2026-12-15 08:00'],
        ['Brief sample', StudyTaskPriority::NotImportantUrgent, '2026-12-15 08:00'],
        ['Scheduled sample', StudyTaskPriority::ImportantNotUrgent, '2026-12-15 08:00'],
        ['Urgent second sample', StudyTaskPriority::ImportantUrgent, '2026-12-18 08:00'],
        ['Urgent first sample', StudyTaskPriority::ImportantUrgent, '2026-12-17 08:00'],
    ] as [$title, $priority, $due]) {
        StudyTask::factory()->for($user)->create(['title' => $title, 'priority' => $priority, 'due_at' => $due]);
    }
    $this->actingAs($user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    Livewire::test(TaskManager::class)
        ->assertSeeInOrder(['Urgent first sample', 'Urgent second sample', 'Scheduled sample', 'Brief sample', 'Do last sample'])
        ->assertDontSee('Other student task')
        ->call('completeTask', $other->id)->assertStatus(404);

    expect($other->fresh()->completed_at)->toBeNull();
});

it('confirms deletion from either lane without touching other tasks', function (): void {
    $user = User::factory()->create();
    $open = StudyTask::factory()->for($user)->create(['title' => 'Open task to remove']);
    $done = StudyTask::factory()->for($user)->create(['title' => 'Done task to remove', 'completed_at' => now()]);
    $remaining = StudyTask::factory()->for($user)->create();
    $other = StudyTask::factory()->create();
    $this->actingAs($user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    $page = Livewire::test(TaskManager::class)
        ->assertSeeHtml("mountAction('deleteTask', { taskId: {$open->id} })")
        ->assertSeeHtml("mountAction('deleteTask', { taskId: {$done->id} })")
        ->mountAction('deleteTask', ['taskId' => $open->id])
        ->assertActionMounted('deleteTask')
        ->unmountAction();
    $this->assertModelExists($open);

    $page->mountAction('deleteTask', ['taskId' => $open->id])->callMountedAction()
        ->assertDontSee($open->title)
        ->mountAction('deleteTask', ['taskId' => $done->id])->callMountedAction()
        ->assertDontSee($done->title)
        ->mountAction('deleteTask', ['taskId' => $other->id])->callMountedAction()->assertStatus(404);

    $this->assertModelMissing($open);
    $this->assertModelMissing($done);
    $this->assertModelExists($remaining);
    $this->assertModelExists($other);
});

it('deletes all tasks for the signed-in owner only after confirming', function (): void {
    $user = User::factory()->create();
    $open = StudyTask::factory()->for($user)->create();
    $done = StudyTask::factory()->for($user)->create(['completed_at' => now()]);
    $other = StudyTask::factory()->create();
    $this->actingAs($user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    $page = Livewire::test(TaskManager::class)->assertActionVisible('deleteAllTasks')
        ->mountAction('deleteAllTasks')->assertActionMounted('deleteAllTasks')
        ->unmountAction();
    expect($user->studyTasks()->count())->toBe(2);

    $page->mountAction('deleteAllTasks')->callMountedAction()
        ->assertActionHidden('deleteAllTasks')
        ->assertSee('No open tasks.')->assertSee('Completed tasks will appear here.');

    $this->assertModelMissing($open);
    $this->assertModelMissing($done);
    $this->assertModelExists($other);
});

it('feeds screened open priorities to both advisors without including completed or other students tasks', function (): void {
    config(['ai.providers.groq.key' => 'test-prompt-guard-key', 'app.key' => 'test-context-key']);
    Http::fake(['https://api.groq.com/openai/v1/chat/completions' => Http::sequence()->push(['choices' => [['message' => ['content' => '0.01']]]])->push(['choices' => [['message' => ['content' => '0.99']]]])]);
    $user = User::factory()->create();
    $semester = Semester::factory()->for($user)->create();
    StudyTask::factory()->for($user)->create(['title' => 'Quick form task', 'priority' => StudyTaskPriority::NotImportantUrgent]);
    StudyTask::factory()->for($user)->create(['title' => 'Economics submission', 'priority' => StudyTaskPriority::ImportantUrgent]);
    StudyTask::factory()->for($user)->create(['title' => 'Finished task', 'completed_at' => now()]);
    StudyTask::factory()->create(['title' => 'Private task']);

    $context = app(BuildStudyAdvisorContext::class)->build($user, $semester);
    $agent = new StudyAdvisor($user, $semester, $context);
    expect(array_column($context['task_manager']['tasks'], 'name'))->toBe(['Economics submission', 'Quick form task'])
        ->and($context['task_manager']['total_open'])->toBe(2)
        ->and($agent->instructions())->toContain('Economics submission')
        ->and((new WebStudyAdvisor($agent))->instructions())->toContain('Economics submission')
        ->not->toContain('Finished task', 'Private task');
    Http::assertSentCount(1);

    StudyTask::factory()->for($user)->create(['title' => 'New title under review', 'priority' => StudyTaskPriority::ImportantUrgent]);
    $screened = app(BuildStudyAdvisorContext::class)->build($user, $semester);
    expect($screened['task_manager'])->toBe(['available' => false, 'tasks' => []]);
});
