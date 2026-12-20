<?php

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows dashboard first and places each sidebar item in its ordered collapsible group', function (): void {
    $user = User::factory()->create(['email' => 'sidebar-test@example.test']);
    config(['studydesk.admin_emails' => [$user->email]]);
    $response = $this->actingAs($user)->withoutVite()->get('/admin');
    $response->assertOk()->assertSeeInOrder(['Planning', 'Attendance tracking', 'Study tools', 'Integrations', 'Profile', 'Support']);

    $groups = array_values(Filament::getCurrentPanel()->getNavigation());
    expect(array_map(fn ($group) => (string) $group->getLabel(), $groups))
        ->toBe(['', 'Planning', 'Attendance tracking', 'Study tools', 'Integrations', 'Profile', 'Support']);
    expect(array_map(fn ($group) => collect($group->getItems())->map(fn ($item) => $item->getLabel())->values()->all(), $groups))
        ->toBe([['Dashboard'], ['Semesters', 'Subjects', 'Timetable', 'Calendar', 'Replan', 'Task Manager', 'YouTube Study Queue', 'Reports'], ['Attendance'], ['Library', 'Quizzes', 'Study Advisor'], ['Telegram'], ['Account settings'], ['Help & FAQs']]);
    foreach (array_slice($groups, 1) as $group) {
        expect($group->isCollapsible())->toBeTrue();
    }
});
