<?php

namespace App\Filament\Pages;

use App\Enums\StudyTaskPriority;
use App\Models\StudyTask;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

class TaskManager extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Task Manager';

    protected static ?string $title = 'Task Manager';

    protected static string|\UnitEnum|null $navigationGroup = 'Planning';

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'task-manager';

    protected string $view = 'filament.pages.task-manager';

    #[Locked]
    public ?int $editingTaskId = null;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && ! $user->isBlocked();
    }

    public function mount(): void
    {
        $this->owner();
    }

    protected function getHeaderActions(): array
    {
        return [$this->addTaskAction()];
    }

    public function addTaskAction(): Action
    {
        return Action::make('addTask')
            ->label('Add task')
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading('Add a task')
            ->modalSubmitActionLabel('Add task')
            ->schema($this->taskFields())
            ->action(function (array $data): void {
                $this->owner()->studyTasks()->create($this->taskData($data));
                Notification::make()->title('Task added')->success()->send();
            });
    }

    public function startEditing(int $taskId): void
    {
        $this->editingTaskId = (int) $this->task($taskId)->getKey();
        $this->mountAction('editTask');
    }

    public function editTaskAction(): Action
    {
        return Action::make('editTask')
            ->modalHeading('Edit task')
            ->schema($this->taskFields())
            ->fillForm(function (): array {
                $task = $this->task($this->editingTaskId ?? 0);

                return [
                    'title' => $task->title,
                    'due_at' => $task->due_at->format('Y-m-d H:i:s'),
                    'priority' => $task->priority->value,
                ];
            })
            ->action(function (array $data): void {
                $this->task($this->editingTaskId ?? 0)->update($this->taskData($data));
                $this->editingTaskId = null;
                Notification::make()->title('Task updated')->success()->send();
            });
    }

    public function completeTask(int $taskId): void
    {
        $task = $this->task($taskId);
        $this->owner()->studyTasks()->whereKey($task->id)->open()->update(['completed_at' => now()]);
    }

    public function reopenTask(int $taskId): void
    {
        $this->task($taskId)->update(['completed_at' => null]);
    }

    protected function getViewData(): array
    {
        $tasks = $this->owner()->studyTasks()->byPriority()->get();
        $open = $tasks->whereNull('completed_at');
        $done = $tasks->whereNotNull('completed_at');

        return [
            'groups' => StudyTaskPriority::cases(),
            'open' => $open->groupBy(fn (StudyTask $task): int => $task->priority->value),
            'done' => $done->groupBy(fn (StudyTask $task): int => $task->priority->value),
            'openCount' => $open->count(),
            'doneCount' => $done->count(),
        ];
    }

    private function taskFields(): array
    {
        return [
            TextInput::make('title')->label('Task name')->required()->maxLength(120)->autofocus(),
            DateTimePicker::make('due_at')->label('Due date and time')->required()->seconds(false)->rules(['date']),
            Select::make('priority')->label('Priority')->required()->options(StudyTaskPriority::options())
                ->default(StudyTaskPriority::ImportantNotUrgent->value)
                ->rules([Rule::in(array_keys(StudyTaskPriority::options()))]),
        ];
    }

    private function taskData(array $data): array
    {
        return [
            'title' => trim($data['title']),
            'due_at' => $data['due_at'],
            'priority' => (int) $data['priority'],
        ];
    }

    private function task(int $id): StudyTask
    {
        return $this->owner()->studyTasks()->findOrFail($id);
    }

    private function owner(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && ! $user->isBlocked(), 403);

        return $user;
    }
}
