<?php

namespace App\Filament\Pages;

use App\Models\AiSecurityEvent;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AiSecurityAudit extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Super Admin';

    protected static ?int $navigationSort = 50;

    protected static ?string $navigationLabel = 'AI Security Audit';

    protected static ?string $title = 'AI Security Audit Log';

    protected static ?string $slug = 'ai-security-audit';

    protected string $view = 'filament.pages.ai-security-audit';

    public static function canAccess(): bool
    {
        $actor = Filament::auth()->user();

        return $actor instanceof User && $actor->canManageAccounts();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => static::canAccess() ? AiSecurityEvent::query()->with('user:id,name') : abort(403))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Time')->dateTime()->sortable(),
                TextColumn::make('user.name')->label('Actor')->placeholder('Unknown or deleted account'),
                TextColumn::make('feature')->searchable(),
                TextColumn::make('outcome')->badge()
                    ->color(fn (string $state) => $state === 'flagged' ? 'danger' : 'warning'),
                TextColumn::make('score')->placeholder('Not available'),
            ])
            ->filters([
                SelectFilter::make('outcome')->options(['flagged' => 'Flagged', 'unavailable' => 'Unavailable']),
            ])
            ->recordAction('viewFlag')
            ->recordActions([
                Action::make('viewFlag')->label('View details')
                    ->authorize(fn (): bool => static::canAccess())
                    ->modal()
                    ->modalHeading('AI security event')
                    ->modalContent(fn (AiSecurityEvent $record) => view('filament.pages.ai-audit-excerpt', [
                        'excerpt' => $record->outcome === 'flagged' ? $record->excerpt : null,
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
            ])
            ->emptyStateHeading('No AI security events');
    }
}
