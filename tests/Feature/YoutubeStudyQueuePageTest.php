<?php

use App\Actions\BuildStudyCalendar;
use App\Filament\Pages\YoutubeStudyQueue;
use App\Models\User;
use App\Models\YoutubeStudyBlock;
use App\Models\YoutubeVideo;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('previews a two-hour video plan and only reserves it after confirmation', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00:00', config('app.timezone')));
    $student = User::factory()->create();
    $video = YoutubeVideo::create([
        'user_id' => $student->id, 'youtube_video_id' => 'Example1234', 'title' => 'Break-even lesson',
        'duration_seconds' => 7200, 'made_for_kids' => false, 'embeddable' => true,
    ]);
    YoutubeVideo::create([
        'user_id' => User::factory()->create()->id, 'youtube_video_id' => 'Example9999',
        'title' => 'Other student private video', 'duration_seconds' => 1800,
    ]);

    $this->actingAs($student)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    $this->get(YoutubeStudyQueue::getUrl())->assertOk()->assertSee('Break-even lesson')->assertDontSee('Other student private video');
    $page = Livewire::test(YoutubeStudyQueue::class)
        ->set('preferredTime', '19:00')
        ->call('previewPlan', $video->id)
        ->assertHasNoErrors()->assertSee('Review 8 proposed blocks');
    expect(YoutubeStudyBlock::count())->toBe(0);

    $page->call('reservePlan')->assertHasNoErrors()->assertSee('Scheduled blocks');
    $blocks = YoutubeStudyBlock::query()->orderBy('starts_at')->get();
    expect($blocks)->toHaveCount(8)
        ->and($blocks[0]->starts_at->format('H:i'))->toBe('19:00')
        ->and($blocks[7]->end_second)->toBe(7200);

    $date = $blocks[0]->starts_at->startOfDay();
    $calendar = app(BuildStudyCalendar::class)->forRange($student, $date, $date);
    expect($calendar[$date->toDateString()][0])->toMatchArray(['type' => 'youtube', 'name' => 'Break-even lesson']);

    $page->call('play', $video->id, $blocks[0]->id)->assertSee('Open in YouTube')
        ->assertSeeHtml('youtube-nocookie.com/embed/Example1234?start=0')
        ->call('completeBlock', $blocks[0]->id)->assertHasNoErrors()->assertSee('Completed blocks');
    expect($blocks[0]->fresh()->completed_at)->not->toBeNull();

    $another = YoutubeVideo::create([
        'user_id' => $student->id, 'youtube_video_id' => 'Example2244',
        'title' => 'Next lesson', 'duration_seconds' => 900,
    ]);
    $page->call('previewPlan', $another->id)->call('reservePlan')->assertHasNoErrors();
    expect(YoutubeStudyBlock::query()->where('youtube_video_id', $another->id)->sole()->starts_at->equalTo($blocks[0]->starts_at))->toBeTrue();
});

it('does not allow one student to preview or plan another account’s video', function (): void {
    $student = User::factory()->create();
    $video = YoutubeVideo::create([
        'user_id' => User::factory()->create()->id, 'youtube_video_id' => 'Example9999',
        'title' => 'Other student private video', 'duration_seconds' => 1800,
    ]);

    $this->actingAs($student)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    Livewire::test(YoutubeStudyQueue::class)->call('play', $video->id, null)->assertStatus(404);
});


it('shows the queue guide until Read is pressed and remembers it per account', function (): void {
    $student = User::factory()->create();
    $anotherStudent = User::factory()->create();
    $this->actingAs($student)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    $this->get(YoutubeStudyQueue::getUrl())->assertOk()->assertSee('How the YouTube Study Queue works')
        ->assertSeeHtml('wire:click="markQueueGuideRead"');
    expect($student->fresh()->youtube_study_queue_guide_read_at)->toBeNull();

    $page = Livewire::test(YoutubeStudyQueue::class)
        ->assertSee('How the YouTube Study Queue works')
        ->call('markQueueGuideRead')->assertHasNoErrors()->assertDispatched('close-modal')
        ->assertDontSee('How the YouTube Study Queue works');
    $readAt = $student->fresh()->youtube_study_queue_guide_read_at;
    expect($readAt)->not->toBeNull()
        ->and($anotherStudent->fresh()->youtube_study_queue_guide_read_at)->toBeNull();

    $this->travel(1)->minutes();
    $page->call('markQueueGuideRead')->assertHasNoErrors();
    expect($student->fresh()->youtube_study_queue_guide_read_at->equalTo($readAt))->toBeTrue();

    $this->get(YoutubeStudyQueue::getUrl())->assertOk()->assertDontSee('How the YouTube Study Queue works');
    $this->actingAs($anotherStudent)->get(YoutubeStudyQueue::getUrl())
        ->assertOk()->assertSee('How the YouTube Study Queue works');
});


it('lets the student edit suggested dates and times before confirming without changing video ranges', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00:00', config('app.timezone')));
    $student = User::factory()->create();
    $video = YoutubeVideo::create([
        'user_id' => $student->id, 'youtube_video_id' => 'Example1234',
        'title' => 'Practice video', 'duration_seconds' => 1200,
    ]);

    $this->actingAs($student)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    $page = Livewire::test(YoutubeStudyQueue::class)
        ->set('preferredTime', '19:00')
        ->call('previewPlan', $video->id)
        ->assertSee('Block 1 date and start time')
        ->assertSet('proposedStartTimes.0', '2026-12-17T19:00')
        ->set('proposedStartTimes.0', '2026-12-19T16:30')
        ->set('proposedStartTimes.1', '2026-12-19T16:40')
        ->call('reservePlan')->assertHasErrors(['proposedStartTimes.1']);
    expect(YoutubeStudyBlock::count())->toBe(0);

    $page->set('proposedStartTimes.1', '2026-12-20T11:45')
        ->call('reservePlan')->assertHasNoErrors()->assertSet('proposedStartTimes', []);
    $blocks = YoutubeStudyBlock::query()->orderBy('starts_at')->get();
    expect($blocks)->toHaveCount(2)
        ->and($blocks[0]->starts_at->format('Y-m-d H:i'))->toBe('2026-12-19 16:30')
        ->and($blocks[0]->ends_at->format('H:i'))->toBe('16:45')
        ->and($blocks[1]->starts_at->format('Y-m-d H:i'))->toBe('2026-12-20 11:45')
        ->and($blocks[1]->ends_at->format('H:i'))->toBe('11:50')
        ->and($blocks[1]->start_second)->toBe(900)
        ->and($blocks[1]->end_second)->toBe(1200);
});
