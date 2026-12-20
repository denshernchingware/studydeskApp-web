<?php

use App\Filament\Pages\HelpFaqs;
use App\Models\Faq;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('shows shared FAQ cards and escaped answers to students without edit controls', function (): void {
    Faq::query()->create([
        'question' => 'Can I read this on mobile?',
        'answer' => "<script>faqFixture()</script>\nYes, open Help & FAQs.",
    ]);

    $this->withoutVite()->get('/admin/help-faqs')->assertRedirect('/admin/login');
    $this->actingAs(User::factory()->create())->get('/admin/help-faqs')
        ->assertOk()
        ->assertSee('Frequently asked questions')
        ->assertSee('How is my attendance percentage calculated?')
        ->assertSee('Can I read this on mobile?')
        ->assertSee('sd-quiz-review__answer--reference', false)
        ->assertSee('<script>faqFixture()</script>')
        ->assertDontSee('<script>faqFixture()</script>', false)
        ->assertDontSee('Add FAQ')
        ->assertDontSee('Edit FAQ')
        ->assertDontSee('Delete FAQ');
});

it('lets an active super admin add, edit and confirm deletion on the FAQ page', function (): void {
    $admin = User::factory()->create();
    $admin->forceFill(['is_super_admin' => true])->save();

    $this->actingAs($admin)->withoutVite()->get('/admin/help-faqs')->assertOk()->assertSee('Add FAQ');
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    $page = Livewire::test(HelpFaqs::class);
    $page->callAction('addFaq', data: ['question' => ' '])->assertHasActionErrors(['question', 'answer']);
    $page->unmountAction();

    $page->callAction('addFaq', data: ['question' => 'How do I start?', 'answer' => 'Add a semester.'])
        ->assertHasNoActionErrors()
        ->assertSee('Add a semester.');

    $faq = Faq::query()->where('question', 'How do I start?')->sole();

    $page->mountAction('editFaq', ['faqId' => $faq->id])
        ->assertActionMounted('editFaq')
        ->assertActionDataSet(['question' => 'How do I start?', 'answer' => 'Add a semester.'])
        ->setActionData(['question' => 'Where do I start?', 'answer' => 'Go to Planning → Semesters.'])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertSee('Where do I start?');

    expect($faq->fresh()->answer)->toBe('Go to Planning → Semesters.');

    $page->mountAction('deleteFaq', ['faqId' => $faq->id])->assertActionMounted('deleteFaq');
    $this->assertDatabaseHas('faqs', ['id' => $faq->id]);
    $page->callMountedAction()->assertDontSee('Where do I start?');
    $this->assertDatabaseMissing('faqs', ['id' => $faq->id]);
});

it('prevents students and blocked administrators from managing FAQs', function (): void {
    $student = User::factory()->create();
    $faq = Faq::query()->firstOrFail();
    $original = $faq->getAttributes();
    $count = Faq::query()->count();

    $this->actingAs($student)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    $page = Livewire::test(HelpFaqs::class);
    foreach (['addFaq', 'editFaq', 'deleteFaq'] as $action) {
        $page->call('mountAction', $action, ['faqId' => $faq->id])
            ->assertActionNotMounted($action);
    }

    expect($faq->fresh()->getAttributes())->toBe($original);
    $this->assertDatabaseCount('faqs', $count);

    $blocked = User::factory()->create();
    $blocked->forceFill(['is_super_admin' => true, 'blocked_at' => now()])->save();
    $this->actingAs($blocked)->get('/admin/help-faqs')->assertForbidden();
});
