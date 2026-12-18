<x-filament-panels::page>
    <style>
        .ytq { display:grid; gap:1rem; --line:#ded8ec; --panel:#faf8ff; --card:#fff; --muted:#625873; }
        .dark .ytq { --line:#413750; --panel:#211b2b; --card:#1a1622; --muted:#cbbfd8; }
        .ytq section,.ytq article { min-width:0; }
        .ytq-box { border:1px solid var(--line); border-radius:1rem; padding:1rem; background:var(--panel); display:grid; gap:.9rem; }
        .ytq-row,.ytq-actions { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:.65rem; }
        .ytq-actions { justify-content:flex-start; }
        .ytq-muted { color:var(--muted); font-size:.875rem; }
        .ytq h2 { font-weight:750; font-size:1.1rem; }
        .ytq h3 { font-weight:700; overflow-wrap:anywhere; }
        .ytq-queue { container-type:inline-size; }
        .ytq-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.65rem; }
        @container (min-width:625px) { .ytq-grid { grid-template-columns:repeat(3,minmax(0,1fr)); } }
        @container (min-width:895px) { .ytq-grid { grid-template-columns:repeat(4,minmax(0,1fr)); } }
        .ytq-card { background:var(--card); border:1px solid var(--line); border-radius:.8rem; padding:.8rem; display:grid; align-content:start; gap:.65rem; }
        .ytq-video { border-radius:.7rem; padding:.6rem; gap:.42rem; grid-template-columns:minmax(0,1fr); }
        .ytq-video h3 { font-size:.9rem; line-height:1.3; display:-webkit-box; -webkit-box-orient:vertical; -webkit-line-clamp:2; overflow:hidden; }
        .ytq-video .ytq-muted,.ytq-video .ytq-field { font-size:.76rem; }
        .ytq-video .ytq-field { min-width:0; grid-template-columns:minmax(0,1fr); }
        .ytq-video .ytq-field select { box-sizing:border-box; width:100%; min-width:0; text-overflow:ellipsis; }
        .ytq-video .ytq-actions { gap:.35rem; }
        .ytq-thumb,.ytq-embed { display:block; width:100%; border-radius:.5rem; aspect-ratio:16/9; background:#201a2a; }
        .ytq-thumb { max-height:7rem; object-fit:cover; }
        .ytq-embed { width:min(100%,32rem); }
        @container (max-width:410px) { .ytq-grid { gap:.55rem; } .ytq-video .ytq-actions>* { width:100%; min-width:0; min-height:2.75rem; } .ytq-video .ytq-field select { min-height:2.75rem; } }
        @container (max-width:350px) { .ytq-grid { grid-template-columns:minmax(0,1fr); } .ytq-thumb { max-height:none; } }
        .ytq-empty { grid-column:1/-1; }
        .ytq-fields { display:flex; flex-wrap:wrap; gap:.8rem; align-items:end; }
        .ytq-field { display:grid; gap:.3rem; flex:0 1 auto; max-width:100%; font-size:.875rem; }
        .ytq-field select,.ytq-field input { min-height:2.35rem; max-width:100%; border:1px solid var(--line); border-radius:.5rem; background:var(--card); padding:.3rem .55rem; color:inherit; }
        .ytq-list { list-style:none; display:grid; gap:.55rem; padding:0; }
        .ytq-list>li { padding:.55rem .65rem; border:1px solid var(--line); border-radius:.6rem; background:var(--card); }
        .ytq-error { color:#b42318; font-weight:600; }
        .dark .ytq-error { color:#fda29b; }
    </style>

    @php
        $clock = static fn ($seconds) => (int) $seconds >= 3600
            ? sprintf('%d:%02d:%02d', intdiv((int) $seconds, 3600), intdiv((int) $seconds % 3600, 60), (int) $seconds % 60)
            : sprintf('%d:%02d', intdiv((int) $seconds, 60), (int) $seconds % 60);
        $playerId = $playing && preg_match('/^[A-Za-z0-9_-]{11}$/D', $playing->youtube_video_id) ? $playing->youtube_video_id : null;
    @endphp

    @if ($showQueueGuide)
        <x-filament::modal
            id="youtube-study-queue-guide"
            heading="How the YouTube Study Queue works"
            description="Turn saved videos into a study plan that fits your timetable."
            width="lg"
            :close-button="false"
            :close-by-clicking-away="false"
            :close-by-escaping="false"
            :restores-focus="false"
            x-init="$nextTick(() => $dispatch('open-modal', { id: 'youtube-study-queue-guide' }))"
        >
            <ol style="display:grid;gap:.8rem;list-style:decimal;padding-inline-start:1.25rem">
                <li><strong>Save and import.</strong> Connect YouTube and choose a private playlist you created. Use YouTube’s Save button to add videos to it, then use Sync videos to pull them in. The built-in Watch Later list isn’t supported.</li>
                <li><strong>Decide what to watch first.</strong> Tag videos with a subject so StudyDesk can prioritize them based on your exam dates, missed classes, and quiz results.</li>
                <li><strong>Fit lessons into your day.</strong> Split a long video into shorter Calendar blocks, such as 15 minutes at a time. Resume where you left off and mark each block done. If study reminders are enabled, you can get them on Telegram.</li>
            </ol>

            <x-slot name="footer">
                <x-filament::button wire:click="markQueueGuideRead" wire:loading.attr="disabled" wire:target="markQueueGuideRead">
                    Read
                </x-filament::button>
            </x-slot>
        </x-filament::modal>
    @endif

    <div class="ytq">
        <section class="ytq-box" aria-labelledby="ytq-connect">
            <div class="ytq-row">
                <div>
                    <h2 id="ytq-connect">Your private YouTube playlist</h2>
                    <p class="ytq-muted">In YouTube, use Save and choose a private playlist you created. Watch Later is not supported.</p>
                </div>
                @if (!$connection)
                    <x-filament::button tag="a" :href="route('youtube.connect')">Connect YouTube</x-filament::button>
                @else
                    <div class="ytq-actions">
                        <x-filament::button color="gray" wire:click="loadPlaylists" wire:loading.attr="disabled">Choose playlist</x-filament::button>
                        @if ($connection->playlist_id)
                            <x-filament::button wire:click="sync" wire:loading.attr="disabled">Sync videos</x-filament::button>
                        @endif
                        <form action="{{ route('youtube.disconnect') }}" method="post" x-data
                              x-on:submit="if (!window.confirm('Disconnect YouTube and remove imported videos and their scheduled reminders from StudyDesk?')) $event.preventDefault()">
                            @csrf
                            <x-filament::button type="submit" color="gray">Disconnect</x-filament::button>
                        </form>
                    </div>
                @endif
            </div>
            @if ($connection && $connection->playlist_id)
                <p class="ytq-muted">Syncing: {{ $connection->playlist_title ?: 'Selected private playlist' }}</p>
            @endif
            @if ($playlistOptions !== [])
                <form wire:submit="savePlaylist" class="ytq-fields">
                    <label class="ytq-field"><span>Private playlist</span>
                        <select wire:model="playlistId">
                            <option value="">Choose a playlist</option>
                            @foreach ($playlistOptions as $id => $title)
                                <option value="{{ $id }}">{{ $title }}</option>
                            @endforeach
                        </select>
                    </label>
                    <x-filament::button type="submit" wire:loading.attr="disabled">Use this playlist</x-filament::button>
                </form>
            @endif
            @if (session('youtube_success')) <p role="status">{{ session('youtube_success') }}</p> @endif
            @if (session('youtube_error')) <p class="ytq-error" role="alert">{{ session('youtube_error') }}</p> @endif
            @error('playlistId') <p class="ytq-error">{{ $message }}</p> @enderror
        </section>

        @if ($playerId)
            <section class="ytq-box" aria-labelledby="ytq-player">
                <div class="ytq-row">
                    <div><h2 id="ytq-player">{{ $playing->title }}</h2><p class="ytq-muted">Resume at {{ $clock($playSecond) }}.</p></div>
                    <x-filament::button color="gray" wire:click="closePlayer">Close player</x-filament::button>
                </div>
                @if ($playing->embeddable && $playing->made_for_kids === false)
                    <iframe class="ytq-embed" wire:key="yt-player-{{ $playerId }}-{{ $playSecond }}" title="YouTube: {{ $playing->title }}"
                            src="https://www.youtube-nocookie.com/embed/{{ $playerId }}?start={{ $playSecond }}&amp;autoplay=0"
                            referrerpolicy="strict-origin-when-cross-origin" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
                @endif
                <x-filament::link :href="'https://www.youtube.com/watch?v='.$playerId.'&t='.$playSecond.'s'" target="_blank" rel="noopener noreferrer">Open in YouTube</x-filament::link>
            </section>
        @endif

        @if ($connection || $videos->isNotEmpty())
            <section class="ytq-box ytq-queue" aria-labelledby="ytq-plan">
                <div class="ytq-row">
                    <div>
                        <h2 id="ytq-plan">To watch</h2>
                        <p class="ytq-muted">StudyDesk priorities use your subjects, exam dates, quiz results and missed classes. They are not YouTube recommendations.</p>
                    </div>
                    <div class="ytq-fields">
                        <label class="ytq-field"><span>Plan from</span><input type="date" min="{{ today()->toDateString() }}" wire:model="startDate"></label>
                        <label class="ytq-field"><span>Minutes per block</span><input type="number" min="5" max="120" wire:model="minutes"></label>
                        <label class="ytq-field"><span>Daily time (optional)</span><input type="time" wire:model="preferredTime"></label>
                    </div>
                </div>
                @foreach (['startDate','minutes','preferredTime','proposedStartTimes','youtube','blocks','video'] as $field)
                    @error($field) <p class="ytq-error" role="alert">{{ $message }}</p> @enderror
                @endforeach
                @if ($proposedBlocks !== [])
                    <form class="ytq-card" wire:key="plan-{{ $planningVideo }}" wire:submit="reservePlan">
                        <h3>Review {{ count($proposedBlocks) }} proposed {{ count($proposedBlocks) === 1 ? 'block' : 'blocks' }}</h3>
                        <p class="ytq-muted">Change the date and start time for any block before adding the plan. Each block keeps its original duration. Times are shown in {{ config('app.timezone') }}. Telegram reminders, if enabled, follow the new times.</p>
                        <ol class="ytq-list">
                            @foreach ($proposedBlocks as $index => $slot)
                                <li wire:key="proposed-block-{{ $planningVideo }}-{{ $index }}">
                                    <label class="ytq-field">
                                        <span>Block {{ $index + 1 }} date and start time</span>
                                        <input type="datetime-local" min="{{ today()->format('Y-m-d\T00:00') }}"
                                            wire:model="proposedStartTimes.{{ $index }}" required>
                                    </label>
                                    <span class="ytq-muted">Duration {{ $clock($slot['end_second'] - $slot['start_second']) }} · Watch {{ $clock($slot['start_second']) }}–{{ $clock($slot['end_second']) }}</span>
                                    @error('proposedStartTimes.'.$index) <p class="ytq-error" role="alert">{{ $message }}</p> @enderror
                                </li>
                            @endforeach
                        </ol>
                        <div class="ytq-actions">
                            <x-filament::button type="submit" wire:loading.attr="disabled">Add to Calendar</x-filament::button>
                            <x-filament::button type="button" color="gray" wire:click="clearPlan">Discard suggestion</x-filament::button>
                        </div>
                    </form>
                @endif
                <div class="ytq-grid">
                    @forelse ($videos as $entry)
                        @php
                            $video = $entry['video'];
                            $thumbnail = is_string($video->thumbnail_url) && in_array(parse_url($video->thumbnail_url, PHP_URL_HOST), ['i.ytimg.com','img.youtube.com'], true)
                                && parse_url($video->thumbnail_url, PHP_URL_SCHEME) === 'https' ? $video->thumbnail_url : null;
                        @endphp
                        <article class="ytq-card ytq-video" wire:key="youtube-video-{{ $video->id }}">
                            @if ($thumbnail) <img class="ytq-thumb" src="{{ $thumbnail }}" alt="" loading="lazy" referrerpolicy="no-referrer"> @endif
                            <h3 title="{{ $video->title }}">{{ $video->title }}</h3>
                            <p class="ytq-muted">YouTube · {{ $video->duration_seconds ? $clock($video->duration_seconds) : 'Duration unavailable' }}</p>
                            <p class="ytq-muted">{{ $entry['reason'] }}</p>
                            <label class="ytq-field"><span>StudyDesk subject</span>
                                <select wire:change="assignSubject({{ $video->id }}, $event.target.value)">
                                    <option value="">Choose a subject</option>
                                    @foreach ($subjects as $subject)
                                        <option value="{{ $subject->id }}" @selected($video->subject_id === $subject->id)>{{ $subject->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <div class="ytq-actions">
                                <x-filament::button size="sm" color="gray" wire:click="play({{ $video->id }}, null)">Preview</x-filament::button>
                                @if ($video->duration_seconds)
                                    <x-filament::button size="sm" wire:click="previewPlan({{ $video->id }})" wire:loading.attr="disabled">Suggest times</x-filament::button>
                                @endif
                            </div>
                        </article>
                    @empty
                        <p class="ytq-muted ytq-empty">No videos to plan. Save a video to your private playlist and sync it here.</p>
                    @endforelse
                </div>
            </section>
        @endif

        <section class="ytq-box" aria-labelledby="ytq-calendar">
            <div class="ytq-row">
                <div><h2 id="ytq-calendar">Scheduled blocks</h2><p class="ytq-muted">A block stays reserved until you finish or move it.</p></div>
                <x-filament::link :href="\App\Filament\Pages\StudyCalendar::getUrl()">Open Calendar</x-filament::link>
            </div>
            @forelse ($pendingBlocks as $block)
                <article class="ytq-card" wire:key="youtube-block-{{ $block->id }}">
                    <h3>{{ $block->video->title }}</h3>
                    <p class="ytq-muted">{{ $block->starts_at->format('D, j M · H:i') }} to {{ $block->ends_at->format('H:i') }}
                        · Planned range {{ $clock($block->start_second) }}–{{ $clock($block->end_second) }} </p>
                    <div class="ytq-actions">
                        <x-filament::button size="sm" wire:click="play({{ $block->video->id }}, {{ $block->id }})">Resume</x-filament::button>
                        <x-filament::button size="sm" color="gray" wire:click="completeBlock({{ $block->id }})" wire:loading.attr="disabled">Mark done</x-filament::button>
                        <x-filament::button size="sm" color="gray" wire:click="startMove({{ $block->id }})">Move</x-filament::button>
                    </div>
                    @if ($movingBlock === $block->id)
                        <form wire:submit="moveBlock" class="ytq-fields">
                            <label class="ytq-field"><span>New start (StudyDesk time)</span><input type="datetime-local" wire:model="moveTo"></label>
                            <x-filament::button size="sm" type="submit" wire:loading.attr="disabled">Save time</x-filament::button>
                            <x-filament::button size="sm" color="gray" wire:click="cancelMove">Cancel</x-filament::button>
                            @error('moveTo') <p class="ytq-error">{{ $message }}</p> @enderror
                        </form>
                    @endif
                </article>
            @empty
                <p class="ytq-muted">No video blocks are booked yet.</p>
            @endforelse
            @if ($finishedVideos->isNotEmpty())
                <div>
                    <h3>Finished videos</h3>
                    <ul class="ytq-list" style="margin-top:.6rem">
                        @foreach ($finishedVideos as $video)
                            <li>{{ $video->title }} <span class="ytq-muted">· Complete</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if ($doneBlocks->isNotEmpty())
                <details>
                    <summary>Completed blocks</summary>
                    <ul class="ytq-list" style="margin-top:.6rem">
                        @foreach ($doneBlocks as $block)
                            <li>{{ $block->video->title }} <span class="ytq-muted">· {{ $clock($block->start_second) }}–{{ $clock($block->end_second) }}</span></li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>
    </div>
</x-filament-panels::page>
