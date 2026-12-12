<?php

namespace App\Filament\Resources\Subjects\Pages;

use App\Actions\ManageSubjectSyllabus;
use App\Actions\PreviewSubjectSyllabus;
use App\Filament\Resources\Subjects\SubjectResource;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\WithFileUploads;

class EditSubject extends EditRecord
{
    use WithFileUploads;

    protected static string $resource = SubjectResource::class;

    protected string $view = 'filament.pages.subject-syllabus';

    public string $syllabusText = '';

    public mixed $syllabusFile = null;

    public string $syllabusDraft = '';

    public function previewSyllabus(PreviewSubjectSyllabus $preview): void
    {
        [, $user] = $this->syllabusOwner();
        $this->resetValidation();

        if ($this->syllabusFile !== null) {
            $this->validateOnly('syllabusFile', ['syllabusFile' => ['required', 'file', 'extensions:txt', 'max:32']]);
        }
        $source = trim($this->syllabusFile?->get() ?? $this->syllabusText);
        $source = ltrim($source, "\xEF\xBB\xBF");

        if ($source === '' || ! mb_check_encoding($source, 'UTF-8') || mb_strlen($source) > 20000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $source) === 1) {
            throw ValidationException::withMessages(['syllabusText' => 'Provide UTF-8 syllabus text between 1 and 20,000 characters.']);
        }

        $this->syllabusDraft = $preview->extract((int) $user->getKey(), $source);
        $this->reset('syllabusText', 'syllabusFile');
    }

    public function saveSyllabusDraft(ManageSubjectSyllabus $syllabus): void
    {
        [$subject, $user] = $this->syllabusOwner();
        $this->validateOnly('syllabusDraft', ['syllabusDraft' => ['required', 'string', 'max:48000']]);
        $syllabus->merge($user, $subject, $syllabus->fromDraft($this->syllabusDraft));
        $this->reset('syllabusDraft');
        $this->resetValidation();
        Notification::make()->title('Syllabus topics saved')->success()->send();
    }

    public function setSyllabusTopicComplete(int $topic, bool $complete, ManageSubjectSyllabus $syllabus): void
    {
        [$subject, $user] = $this->syllabusOwner();
        $syllabus->complete($user, $subject, $topic, $complete);
    }

    public function setSyllabusTopicMinutes(int $topic, mixed $minutes, ManageSubjectSyllabus $syllabus): void
    {
        [$subject, $user] = $this->syllabusOwner();
        $field = 'topicMinutes.'.$topic;
        $minutes = $minutes === '' ? null : $minutes;
        Validator::make(['topicMinutes' => [$topic => $minutes]], [$field => ['nullable', 'integer', 'between:1,6000']])->validate();
        $syllabus->estimate($user, $subject, $topic, $minutes === null ? null : (int) $minutes);
        $this->resetValidation($field);
    }

    protected function getViewData(): array
    {
        [$subject, $user] = $this->syllabusOwner();
        $syllabus = app(ManageSubjectSyllabus::class);
        $changes = null;

        if (filled($this->syllabusDraft) && mb_strlen($this->syllabusDraft) <= 48000) {
            try {
                $changes = $syllabus->changes($user, $subject, $syllabus->fromDraft($this->syllabusDraft));
            } catch (ValidationException) {
                // Keep the editable preview visible while its format is unfinished.
            }
        }

        return [
            'syllabus' => $syllabus->progress($subject),
            'syllabusChanges' => $changes,
        ];
    }

    /** @return array{Subject, User} */
    private function syllabusOwner(): array
    {
        $subject = $this->getRecord();
        $user = Filament::auth()->user();
        abort_unless($subject instanceof Subject && $user instanceof User, 403);
        Gate::forUser($user)->authorize('update', $subject);

        return [$subject, $user];
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription('Deleting this subject also removes its timetable slots and attendance marks.'),
        ];
    }
}
