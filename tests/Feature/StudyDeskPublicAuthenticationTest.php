<?php

use App\Filament\Auth\RegisterStudent;
use App\Filament\Auth\RequestAccountPasswordReset;
use App\Filament\Auth\ResetAccountPassword;
use App\Filament\Pages\ManageAccounts;
use App\Models\User;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
});

it('links from sign in to public registration and password recovery', function (): void {
    $this->get('/admin/login')->assertOk()
        ->assertSee('/admin/register')
        ->assertSee('/admin/password-reset/request');
    $this->get('/admin/register')->assertOk()->assertSee('Confirm password');
    $this->get('/admin/password-reset/request')->assertOk();
});

it('creates and signs in a student without accepting extra account fields', function (): void {
    Livewire::test(RegisterStudent::class)
        ->set('data', [
            'email' => 'New.Student@Example.test',
            'password' => 'StudyDesk trial password',
            'passwordConfirmation' => 'StudyDesk trial password',
            'name' => 'Not the assigned name',
            'is_super_admin' => true,
            'role' => 'admin',
        ])->call('register')->assertHasNoErrors()->assertRedirect();

    $student = User::query()->where('email', 'new.student@example.test')->sole();

    $this->assertAuthenticatedAs($student);
    expect($student->name)->toBe('new.student')
        ->and($student->is_super_admin)->toBeFalse()
        ->and($student->canManageAccounts())->toBeFalse()
        ->and(Hash::check('StudyDesk trial password', $student->password))->toBeTrue();

    $this->get('/admin/accounts')->assertForbidden();
});

it('rejects a mismatched or byte-oversized password', function (string $password, string $confirmation): void {
    Livewire::test(RegisterStudent::class)
        ->set('data.email', 'mismatch@example.test')
        ->set('data.password', $password)
        ->set('data.passwordConfirmation', $confirmation)
        ->call('register')->assertHasErrors('data.password');

    $this->assertDatabaseMissing('users', ['email' => 'mismatch@example.test']);
})->with([
    'mismatch' => ['StudyDesk trial password', 'Not the same password'],
    'over bcrypt limit' => [str_repeat('界', 25), str_repeat('界', 25)],
]);

it('rejects duplicate and reserved administrator emails regardless of case', function (string $email): void {
    config(['studydesk.admin_emails' => ['owner@example.test']]);
    User::factory()->create(['email' => 'Legacy.Student@example.test']);

    Livewire::test(RegisterStudent::class)
        ->set('data.email', $email)
        ->set('data.password', 'StudyDesk trial password')
        ->set('data.passwordConfirmation', 'StudyDesk trial password')
        ->call('register')->assertHasErrors('data.email');

    $this->assertDatabaseCount('users', 1);
})->with(['legacy.student@EXAMPLE.test', 'OWNER@EXAMPLE.test']);

it('sends a reset email, opens the link, accepts it once, and signs in with the new password', function (): void {
    Notification::fake();
    $user = User::factory()->create(['password' => 'Old StudyDesk password']);

    Livewire::test(RequestAccountPasswordReset::class)
        ->set('data.email', $user->email)->call('request')->assertHasNoErrors()
        ->assertNotified('Check your email');

    $notification = Notification::sent($user, ResetPasswordNotification::class)->sole();
    $this->get($notification->url)->assertOk();
    $token = $notification->token;

    Livewire::test(ResetAccountPassword::class, ['email' => $user->email, 'token' => $token])
        ->set('password', 'New StudyDesk password')
        ->set('passwordConfirmation', 'New StudyDesk password')
        ->call('resetPassword')->assertHasNoErrors()->assertRedirect('/admin/login');

    expect(Hash::check('New StudyDesk password', $user->fresh()->password))->toBeTrue()
        ->and(Password::tokenExists($user, $token))->toBeFalse();

    Livewire::test(ResetAccountPassword::class, ['email' => $user->email, 'token' => $token])
        ->set('password', 'Replay StudyDesk password')
        ->set('passwordConfirmation', 'Replay StudyDesk password')
        ->call('resetPassword')->assertNoRedirect();
    expect(Hash::check('New StudyDesk password', $user->fresh()->password))->toBeTrue();

    Livewire::test(Login::class)
        ->set('data.email', $user->email)
        ->set('data.password', 'New StudyDesk password')
        ->call('authenticate')->assertHasNoErrors()->assertRedirect();
    $this->assertAuthenticatedAs($user);
});

it('renders and addresses the reset link email using the in-memory mail transport', function (): void {
    config(['mail.default' => 'array']);
    $user = User::factory()->create(['email' => 'student@example.test']);

    Livewire::test(RequestAccountPasswordReset::class)
        ->set('data.email', $user->email)->call('request')->assertHasNoErrors();

    $mail = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();

    expect($mail->getTo()[0]->getAddress())->toBe($user->email)
        ->and($mail->getHtmlBody())->toContain('/admin/password-reset/reset?', 'token=');
});

it('does not send reset email for unknown or blocked accounts or disclose their status', function (): void {
    Notification::fake();
    $blocked = User::factory()->create();
    $blocked->forceFill(['blocked_at' => now()])->save();

    foreach (['unknown@example.test', $blocked->email] as $email) {
        Livewire::test(RequestAccountPasswordReset::class)
            ->set('data.email', $email)->call('request')->assertHasNoErrors()
            ->assertNotified('Check your email');
    }

    Notification::assertNothingSent();
});

it('counts every account on the super admin dashboard and groups the list under Accounts', function (): void {
    $admin = User::factory()->create();
    $admin->forceFill(['is_super_admin' => true])->save();
    $blocked = User::factory()->create();
    $blocked->forceFill(['blocked_at' => now()])->save();
    $student = User::factory()->create();

    $this->actingAs($admin)->get('/admin/accounts')->assertOk()->assertSee('Total users')
        ->assertSee('data-testid="total-users">3</p>', false);

    $group = collect(Filament::getCurrentPanel()->getNavigation())
        ->first(fn ($group): bool => $group->getLabel() === 'Accounts');

    expect(collect($group->getItems())->map(fn ($item) => $item->getLabel())->all())->toBe(['Users']);
    Livewire::test(ManageAccounts::class)->assertCanSeeTableRecords([$admin, $student, $blocked]);

    $this->actingAs($student)->get('/admin/accounts')->assertForbidden();
    $this->get('/admin')->assertOk()->assertDontSee('Total users');
});
