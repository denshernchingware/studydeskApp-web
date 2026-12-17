<?php

use App\Filament\Resources\Reports\Pages\ListStudyReports;
use App\Models\StudyReport;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('lists and filters only the signed-in student’s published reports', function (): void {
    $this->travelTo(now()->setDate(2026, 12, 20)->setTime(18, 0));
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $weekly = scheduledResourceReport($owner, 'weekly', '2026-12-07', '2026-12-13', now());
    $monthly = scheduledResourceReport($owner, 'monthly', '2026-11-01', '2026-11-30', now()->subDay());
    $future = scheduledResourceReport($owner, 'weekly', '2026-12-14', '2026-12-20', now()->addDay());
    $private = scheduledResourceReport($other, 'monthly', '2026-10-01', '2026-10-31', now()->subDay());

    $this->actingAs($owner)->withoutVite();
    $this->get(route('filament.admin.resources.reports.index'))->assertOk()
        ->assertSee('7 Dec 2026')->assertSee('1 Nov 2026')
        ->assertDontSee('14 Dec 2026')->assertDontSee('1 Oct 2026');
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    Livewire::test(ListStudyReports::class)
        ->assertCanSeeTableRecords([$weekly, $monthly])
        ->assertCanNotSeeTableRecords([$future, $private])
        ->filterTable('type', 'monthly')
        ->assertCanSeeTableRecords([$monthly])
        ->assertCanNotSeeTableRecords([$weekly]);
});

it('protects the report detail URL and escapes report content', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $report = scheduledResourceReport($owner, 'weekly', '2026-12-07', '2026-12-13', now()->subDay());
    $future = scheduledResourceReport($owner, 'weekly', '2026-12-14', '2026-12-20', now()->addDay());
    $url = route('filament.admin.resources.reports.view', ['record' => $report->getKey()]);
    $this->withoutVite()->get($url)->assertRedirect();
    $this->actingAs($other)->get($url)->assertNotFound();
    $this->actingAs($owner)->get(route('filament.admin.resources.reports.view', ['record' => $future->getKey()]))->assertNotFound();
    $this->get($url)->assertOk()->assertSee('Weekly study report')->assertSee('8 present of 10 expected')
        ->assertSee('Not tested yet in this period')
        ->assertSee('Review <b>probability</b>')->assertDontSee('Review <b>probability</b>', false);
});

function scheduledResourceReport(User $owner, string $type, string $start, string $end, mixed $published): StudyReport
{
    return StudyReport::query()->forceCreate([
        'user_id' => $owner->getKey(),
        'type' => $type,
        'period_start' => $start,
        'period_end' => $end,
        'published_at' => $published,
        'payload' => [
            'attendance' => ['expected' => 10, 'present' => 8, 'absent' => 1, 'unmarked' => 1, 'percentage' => 80],
            'quizzes' => ['attempts' => 0],
            'next_actions' => ['Review <b>probability</b>'],
        ],
    ]);
}
