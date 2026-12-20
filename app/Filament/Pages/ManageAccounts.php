<?php

namespace App\Filament\Pages;

use App\Actions\ManageStudyDeskAccounts;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class ManageAccounts extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|\UnitEnum|null $navigationGroup = 'Accounts';

    protected static ?string $navigationLabel = 'Users';

    protected static ?string $title = 'Super Admin dashboard';

    protected static ?string $slug = 'accounts';

    protected string $view = 'filament.pages.manage-accounts';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->canManageAccounts();
    }

    public function totalUsers(): int
    {
        abort_unless(static::canAccess(), 403);

        return User::query()->count();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => static::canAccess() ? User::query() : abort(403))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('role')->state(fn (User $record) => $record->is_super_admin ? 'Super Admin' : 'Student')->badge(),
                TextColumn::make('status')->state(fn (User $record) => $record->isBlocked() ? 'Blocked' : 'Active')
                    ->badge()->color(fn (string $state) => $state === 'Blocked' ? 'danger' : 'success'),
                TextColumn::make('created_at')->label('Created')->dateTime()->sortable(),
            ])->recordActions([
                Action::make('block')->label('Block')->color('danger')->requiresConfirmation()
                    ->modalDescription('This blocks sign-in and existing sessions. The student’s records are kept.')
                    ->visible(fn (User $record) => ! $record->is_super_admin && ! $record->isBlocked())
                    ->action(fn (User $record) => $this->changeStatus($record, true)),
                Action::make('unblock')->label('Unblock')->requiresConfirmation()
                    ->visible(fn (User $record) => ! $record->is_super_admin && $record->isBlocked())
                    ->action(fn (User $record) => $this->changeStatus($record, false)),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createStudent')->label('Add student')->schema([
                TextInput::make('name')->required()->maxLength(120),
                TextInput::make('email')->email()->required()->maxLength(254),
                TextInput::make('password')->label('Initial password')->password()->required()->minLength(12)->maxLength(72)
                    ->helperText('Share this securely with the student. They can change it in Account settings.'),
            ])->action(function (array $data, Action $action): void {
                try {
                    app(ManageStudyDeskAccounts::class)->createStudent($this->actor(), $data['name'], $data['email'], $data['password']);
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title($e->validator->errors()->first())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title('Student account created')->send();
            }),
        ];
    }

    private function changeStatus(User $record, bool $blocked): void
    {
        app(ManageStudyDeskAccounts::class)->setBlocked($this->actor(), $record->id, $blocked);
        Notification::make()->success()->title($blocked ? 'Account blocked' : 'Account unblocked')->send();
    }

    private function actor(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->canManageAccounts(), 403);

        return $user;
    }
}
