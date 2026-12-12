<?php

use App\Actions\ManageStudyDeskAccounts;
use App\Filament\Pages\ManageAccounts;
use App\Models\User;
use App\Models\Subject;
use App\Models\Semester;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

function studentSubject(User $user, string $title): Subject
{
    $semester = Semester::factory()->for($user)->create();
    $user->forceFill(['active_semester_id' => $semester->id])->save();

    return Subject::factory()->for($user)->for($semester)->create(['name' => $title]);
}

it('allows students to sign in but keeps subjects private and super admin settings out of student navigation', function (): void {
    $one = User::factory()->create();
    $two = User::factory()->create();
    $oneSubject = studentSubject($one, 'First student fixture');
    $twoSubject = studentSubject($two, 'Second student fixture');

    $this->withoutVite()->actingAs($one)->get('/admin/subjects')->assertOk()
        ->assertSee($oneSubject->name)->assertDontSee($twoSubject->name)->assertDontSee('Super Admin');
    $this->get('/admin/subjects/'.$twoSubject->id.'/edit')->assertNotFound();
    $this->get('/admin/accounts')->assertForbidden();
    $this->actingAs($two)->get('/admin/subjects')->assertOk()->assertSee($twoSubject->name)->assertDontSee($oneSubject->name);
});

it('shows all accounts to a super admin and can create, block and unblock a student', function (): void {
    $admin = User::factory()->create();
    $admin->forceFill(['is_super_admin' => true])->save();
    $existing = User::factory()->create(['name' => 'Existing student fixture']);
    $accounts = app(ManageStudyDeskAccounts::class);

    $this->actingAs($admin)->withoutVite()->get('/admin/accounts')->assertOk()->assertSee('Super Admin dashboard');
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    Livewire::test(ManageAccounts::class)->assertCanSeeTableRecords([$existing, $admin]);
    $student = $accounts->createStudent($admin, 'New student fixture', 'STUDENT@EXAMPLE.TEST', 'Unique test-pass 98');
    expect($student->email)->toBe('student@example.test')
        ->and($student->canManageAccounts())->toBeFalse()
        ->and(Hash::check('Unique test-pass 98', $student->password))->toBeTrue();
    $subject = studentSubject($student, 'Preserved fixture');
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert(['id' => 'fixture-student-session', 'user_id' => $student->id, 'payload' => '', 'last_activity' => 20]);

    $accounts->setBlocked($admin, $student->id, true);
    expect($student->fresh()->isBlocked())->toBeTrue();
    $this->assertDatabaseMissing('sessions', ['id' => 'fixture-student-session']);
    $this->assertDatabaseHas('subjects', ['id' => $subject->id]);
    $this->actingAs($student->fresh())->get('/admin')->assertForbidden();
    $this->get('/admin/quizzes')->assertForbidden();
    expect(fn () => $accounts->setBlocked($student, $existing->id, true))->toThrow(HttpException::class)
        ->and(fn () => $accounts->setBlocked($admin, $admin->id, true))->toThrow(ValidationException::class);

    $accounts->setBlocked($admin, $student->id, false);
    expect($student->fresh()->isBlocked())->toBeFalse();
    $this->actingAs($student->fresh())->get('/admin')->assertOk();
});

it('persists the authentication gate for Livewire updates', function (): void {
    $panel = Filament::getDefaultPanel();
    $panel->boot();
    expect(app(\Livewire\Mechanisms\PersistentMiddleware\PersistentMiddleware::class)->getPersistentMiddleware())
        ->toContain(\Filament\Http\Middleware\Authenticate::class);
});
