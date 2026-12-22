<?php

namespace App\Filament\Pages;

use App\Actions\BuildAdvisorDocumentContext;
use App\Actions\ChatWithStudyAdvisor;
use App\Actions\FormatStudyAdvisorReply;
use App\Models\Semester;
use App\Models\StudyResource;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;

class StudyAdvisorChat extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $navigationLabel = 'Study Advisor';

    protected static string|\UnitEnum|null $navigationGroup = 'Study tools';

    protected static ?int $navigationSort = 20;

    protected static ?string $title = 'Study Advisor';

    protected static ?string $slug = 'study-advisor';

    protected string $view = 'filament.pages.study-advisor-chat';

    public string $question = '';

    #[Locked]
    public array $documentIds = [];

    #[Url(as: 'chat', except: '')]
    public string $chatKey = '';

    #[Locked]
    public string $draftThread;

    #[Locked]
    public int $conversationLimit = 25;

    #[Locked]
    public string $requestId;

    #[Locked]
    public int $historyLimit = 25;

    public function mount(ChatWithStudyAdvisor $chat): void
    {
        $user = $this->owner();
        $this->draftThread = (string) Str::uuid();
        $this->requestId = (string) Str::uuid();
        if ($this->chatKey === '') {
            $this->chatKey = $chat->conversations($user, 1)[0]['key'] ?? '';
        } else {
            abort_if($chat->conversation($user, $this->chatKey) === null, 404);
        }
        $this->restoreDocuments($chat, $user);
    }

    public static function canAccess(): bool
    {
        return Filament::auth()->user() instanceof User;
    }

    public function sendQuestion(ChatWithStudyAdvisor $chat): void
    {
        $user = $this->owner();
        [$semester, $thread] = $this->selectedConversation($chat, $user);
        if ($semester === null) {
            throw ValidationException::withMessages(['question' => 'Choose an active semester before sending a message.']);
        }

        $chat->send($user, $semester, $this->question, $this->requestId, function (string $partial): void {
            // Livewire flushes chunks directly to HTTP; feature tests verify the service callback separately.
            if (! app()->runningUnitTests()) {
                $this->stream(name: 'advisorAnswer', content: FormatStudyAdvisorReply::html($partial, streaming: true), replace: true);
            }
        }, thread: $thread, documentIds: $this->documentIds);
        $this->chatKey = $thread ?? 'legacy-'.$semester->getKey();
        $this->reset('question');
        $this->resetValidation('question');
        $this->requestId = (string) Str::uuid();
        $this->dispatch('study-advisor-scroll');
    }

    public function startNewChat(): void
    {
        $this->owner();
        $this->chatKey = '';
        $this->draftThread = (string) Str::uuid();
        $this->documentIds = [];
        $this->prepareComposer();
    }

    public function openChat(string $key, ChatWithStudyAdvisor $chat): void
    {
        abort_if($chat->conversation($this->owner(), $key) === null, 404);
        $this->chatKey = $key;
        $this->restoreDocuments($chat, $this->owner());
        $this->prepareComposer();
    }

    #[Renderless]
    public function searchDocuments(string $query = ''): array
    {
        $query = mb_substr(trim($query), 0, 255);

        return StudyResource::query()->where('user_id', $this->owner()->getKey())
            ->whereNotIn('id', $this->documentIds)
            ->when($query !== '', fn ($builder) => $builder->where('original_name', 'like', '%'.$query.'%'))
            ->orderBy('original_name')->orderBy('id')->limit(20)
            ->get(['id', 'original_name', 'kind', 'extraction_status'])
            ->map(fn (StudyResource $document): array => [
                'id' => $document->id,
                'name' => $document->original_name,
                'kind' => strtoupper($document->kind),
                'ready' => $document->extraction_status === 'ready',
            ])->all();
    }

    public function selectDocument(int $id, ?string $draft = null): bool
    {
        if (in_array($id, $this->documentIds, true)) {
            return true;
        }
        if ($draft !== null && mb_strlen($draft) > 2000) {
            throw ValidationException::withMessages(['question' => 'Your message is too long.']);
        }
        if (count($this->documentIds) >= BuildAdvisorDocumentContext::MAX_DOCUMENTS) {
            throw ValidationException::withMessages(['question' => 'Choose up to three documents per conversation. Remove one to add another.']);
        }
        $document = StudyResource::query()->where('user_id', $this->owner()->getKey())
            ->where('extraction_status', 'ready')->whereKey($id)->first(['id']);
        if ($document === null) {
            throw ValidationException::withMessages(['question' => 'Choose a readable document from your own Library.']);
        }
        $this->documentIds[] = $id;
        if ($draft !== null) {
            $this->question = $draft;
        }
        $this->resetValidation('question');

        return true;
    }

    public function removeDocument(int $id): void
    {
        $this->owner();
        $this->documentIds = array_values(array_diff($this->documentIds, [$id]));
        $this->resetValidation('question');
    }

    private function restoreDocuments(ChatWithStudyAdvisor $chat, User $user): void
    {
        [$semester, $thread] = $this->selectedConversation($chat, $user);
        $last = $semester === null || $this->chatKey === '' ? [] : $chat->recent($user, $semester, 1, $thread);
        $ids = $last[0]['document_ids'] ?? [];
        $this->documentIds = StudyResource::query()->where('user_id', $user->getKey())
            ->whereKey($ids)->where('extraction_status', 'ready')->pluck('id')->all();
    }

    public function loadMoreConversations(): void
    {
        $this->owner();
        $this->conversationLimit = min(100, $this->conversationLimit + 25);
    }

    private function prepareComposer(): void
    {
        $this->reset('question', 'historyLimit');
        $this->resetValidation('question');
        $this->requestId = (string) Str::uuid();
        $this->dispatch('study-advisor-scroll');
    }

    public function loadEarlier(): void
    {
        $this->historyLimit = min(100, $this->historyLimit + 25);
    }

    protected function getViewData(): array
    {
        $user = $this->owner();
        $chat = app(ChatWithStudyAdvisor::class);
        [$semester, $thread] = $this->selectedConversation($chat, $user);
        $conversations = $chat->conversations($user, $this->conversationLimit);

        $turns = $semester === null || $this->chatKey === '' ? [] : $chat->recent($user, $semester, $this->historyLimit, $thread);
        $ids = array_unique(array_merge($this->documentIds, ...array_column($turns, 'document_ids')));
        $documentNames = StudyResource::query()->where('user_id', $user->getKey())->whereKey($ids)->pluck('original_name', 'id');

        return [
            'activeSemester' => $semester,
            'turns' => $turns,
            'conversations' => $conversations,
            'documentNames' => $documentNames,
        ];
    }

    /** @return array{Semester|null, string|null} */
    private function selectedConversation(ChatWithStudyAdvisor $chat, User $user): array
    {
        if ($this->chatKey === '') {
            return [$this->activeSemester($user), $this->draftThread];
        }

        $selection = $chat->conversation($user, $this->chatKey);
        abort_if($selection === null, 404);

        return $selection;
    }

    private function owner(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function activeSemester(User $user): ?Semester
    {
        return $user->active_semester_id === null ? null : $user->semesters()->find($user->active_semester_id);
    }
}
