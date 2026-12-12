<?php

use App\Filament\Pages\AccountSettings;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->profileUser = User::factory()->create([
        'name' => 'Initial name',
        'email' => 'profile-test@example.test',
        'password' => 'InitialStudyDesk123',
        'remember_token' => 'old-token',
    ]);
    config(['studydesk.admin_emails' => [$this->profileUser->email, 'updated-profile@example.test']]);
    Filament::setCurrentPanel(Filament::getDefaultPanel());
});

it('requires a signed in user for account settings', function (): void {
    $this->get('/admin/account-settings')->assertRedirect('/admin/login');
});

it('changes own name and requires current password before any email change', function (): void {
    $other = User::factory()->create(['name' => 'Another account']);
    $this->actingAs($this->profileUser)->withoutVite();
    $page = Livewire::test(AccountSettings::class)->assertSet('name', 'Initial name')
        ->set('name', ' Updated name ')->call('saveProfile')->assertHasNoErrors();
    expect($this->profileUser->fresh()->name)->toBe('Updated name');
    $page->set('email', $other->email)->call('saveProfile')->assertHasErrors('email');
    $page->set('email', 'Updated-Profile@Example.Test')->call('saveProfile')->assertHasErrors('profilePassword');
    expect($this->profileUser->fresh()->email)->toBe('profile-test@example.test');

    $page->set('profilePassword', 'InitialStudyDesk123')->call('saveProfile')->assertHasNoErrors()
        ->assertSet('profilePassword', '');
    expect($this->profileUser->fresh()->email)->toBe('updated-profile@example.test')
        ->and($this->profileUser->fresh()->email_verified_at)->toBeNull()
        ->and($other->fresh()->name)->toBe('Another account');
});

it('requires confirmation and the old password, rotates remembered access, and stays signed in', function (): void {
    $this->actingAs($this->profileUser)->withoutVite();
    $page = Livewire::test(AccountSettings::class);
    $page->set('newPassword', 'NewStudyDesk321')->set('newPassword_confirmation', 'not-matching')
        ->call('changePassword')->assertHasErrors('newPassword');
    $page->set('currentPassword', 'WrongPassword123')->set('newPassword', 'NewStudyDesk321')
        ->set('newPassword_confirmation', 'NewStudyDesk321')->call('changePassword')->assertHasErrors('currentPassword');
    expect(Hash::check('InitialStudyDesk123', $this->profileUser->fresh()->password))->toBeTrue();
    $page->set('currentPassword', 'InitialStudyDesk123')->set('newPassword', 'NewStudyDesk321')
        ->set('newPassword_confirmation', 'NewStudyDesk321')->call('changePassword')->assertHasNoErrors()
        ->assertSet('currentPassword', '')->assertSet('newPassword', '')->assertSet('newPassword_confirmation', '');
    $user = $this->profileUser->fresh();
    expect(Hash::check('NewStudyDesk321', $user->password))->toBeTrue()
        ->and(Hash::check('InitialStudyDesk123', $user->password))->toBeFalse()
        ->and($user->getRememberToken())->toBe('');
    $this->assertAuthenticatedAs($user);
    $this->get('/admin/account-settings')->assertOk();
});
