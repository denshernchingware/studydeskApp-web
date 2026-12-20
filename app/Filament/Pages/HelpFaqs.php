<?php

namespace App\Filament\Pages;

use App\Models\Faq;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class HelpFaqs extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static string|\UnitEnum|null $navigationGroup = 'Support';

    protected static ?string $title = 'Help & FAQs';

    protected static ?string $slug = 'help-faqs';

    protected string $view = 'filament.pages.help-faqs';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && ! $user->isBlocked();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);

        return [
            'faqs' => Faq::query()->orderBy('id')->get(),
            'canManageFaqs' => $this->canManageFaqs(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [$this->addFaqAction()];
    }

    public function addFaqAction(): Action
    {
        return Action::make('addFaq')
            ->label('Add FAQ')
            ->icon(Heroicon::OutlinedPlus)
            ->authorize(fn (): bool => $this->canManageFaqs())
            ->schema($this->faqFields())
            ->action(function (array $data): void {
                abort_unless($this->canManageFaqs(), 403);

                Faq::query()->create($this->faqData($data));
                Notification::make()->title('FAQ added')->success()->send();
            });
    }

    public function editFaqAction(): Action
    {
        return Action::make('editFaq')
            ->label('Edit FAQ')
            ->authorize(fn (): bool => $this->canManageFaqs())
            ->schema($this->faqFields())
            ->fillForm(fn (array $arguments): array => $this->faq($arguments)->only(['question', 'answer']))
            ->action(function (array $data, array $arguments): void {
                $this->faq($arguments)->update($this->faqData($data));
                Notification::make()->title('FAQ updated')->success()->send();
            });
    }

    public function deleteFaqAction(): Action
    {
        return Action::make('deleteFaq')
            ->label('Delete FAQ')
            ->color('danger')
            ->authorize(fn (): bool => $this->canManageFaqs())
            ->requiresConfirmation()
            ->modalHeading('Delete this FAQ?')
            ->modalDescription('This removes the question and answer from Help & FAQs for everyone.')
            ->modalSubmitActionLabel('Delete FAQ')
            ->action(function (array $arguments): void {
                $this->faq($arguments)->delete();
                Notification::make()->title('FAQ deleted')->success()->send();
            });
    }

    private function canManageFaqs(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->canManageAccounts();
    }

    private function faqFields(): array
    {
        return [
            TextInput::make('question')->required()->maxLength(220)->autofocus(),
            Textarea::make('answer')->required()->maxLength(5000)->rows(6),
        ];
    }

    private function faqData(array $data): array
    {
        return [
            'question' => trim($data['question']),
            'answer' => trim($data['answer']),
        ];
    }

    private function faq(array $arguments): Faq
    {
        abort_unless($this->canManageFaqs(), 403);

        $id = $arguments['faqId'] ?? null;
        abort_unless(is_int($id) && $id > 0, 404);

        return Faq::query()->findOrFail($id);
    }
}
