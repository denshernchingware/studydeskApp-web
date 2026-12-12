<?php

namespace App\Filament\Pages;

use App\Actions\ChatWithStudyAdvisor;
use App\Actions\FormatStudyAdvisorReply;
use App\Models\Semester;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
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
        }, thread: $thread);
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
        $this->prepareComposer();
    }

    public function openChat(string $key, ChatWithStudyAdvisor $chat): void
    {
        abort_if($chat->conversation($this->owner(), $key) === null, 404);
        $this->chatKey = $key;
        $this->prepareComposer();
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

        return [
            'activeSemester' => $semester,
            'turns' => $semester === null || $this->chatKey === '' ? [] : $chat->recent($user, $semester, $this->historyLimit, $thread),
            'conversations' => $conversations,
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
