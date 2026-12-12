<?php

namespace App\Filament\Resources\Subjects\Pages;

use App\Actions\BuildExamStudyPlan;
use App\Filament\Resources\Semesters\SemesterResource;
use App\Filament\Resources\Subjects\SubjectResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Validator;

class ListSubjects extends ListRecords
{
    protected static string $resource = SubjectResource::class;

    protected string $view = 'filament.pages.subjects-list';

    public bool $showExamPlan = false;

    public ?string $examPlanStart = '18:00';

    public string|int|null $examPlanMinutes = 90;

    /**
     * @return array<string, mixed>|null
     */
    private function buildExamStudyPlan(): ?array
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User, 403);
        $semester = $user->semesters()->find($user->active_semester_id);
        abort_unless($semester !== null, 404);

        $input = Validator::make(
            ['start' => $this->examPlanStart, 'minutes' => $this->examPlanMinutes],
            ['start' => ['required', 'date_format:H:i'], 'minutes' => ['required', 'integer', 'between:15,360']],
        );

        if ($input->fails()) {
            return null;
        }

        return app(BuildExamStudyPlan::class)->build($user, $semester, $this->examPlanStart, (int) $this->examPlanMinutes);
    }

    public function examStudyPlanAction(): Action
    {
        return Action::make('examStudyPlan')
            ->label(fn (): string => $this->showExamPlan ? 'Hide exam study plan' : 'Exam study plan')
            ->action(function (): void {
                $this->showExamPlan = ! $this->showExamPlan;
            })
            ->visible(fn (): bool => filled(Filament::auth()->user()?->active_semester_id));
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $visible = $this->showExamPlan && filled(Filament::auth()->user()?->active_semester_id);

        return [
            'examPlanVisible' => $visible,
            'examPlan' => $visible ? $this->buildExamStudyPlan() : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->visible(function (): bool {
                    $user = Filament::auth()->user();

                    return $user instanceof User && filled($user->active_semester_id);
                }),
            $this->examStudyPlanAction(),
            Action::make('createSemester')
                ->label('Create a semester first')
                ->url(SemesterResource::getUrl('create'))
                ->visible(function (): bool {
                    $user = Filament::auth()->user();

                    return ! ($user instanceof User) || blank($user->active_semester_id);
                }),
        ];
    }
}
