<x-filament-panels::page>
    <style>
        .sd-quiz-score { inset: 0; margin: auto; padding: 0; max-width: calc(100vw - 2rem); width: 25rem; max-height: calc(100dvh - 2rem); border: 1px solid #dcd8ef; border-radius: 1.25rem; color: #241e3b; background: #fff; box-shadow: 0 1.5rem 4rem #1e153c40; }
        .sd-quiz-score::backdrop { background: #16112895; }
        .dark .sd-quiz-score { color: #f5f1ff; background: #211b31; border-color: #4b4263; }
        .sd-quiz-score__content { display: grid; justify-items: center; gap: .9rem; padding: 1.75rem 1.25rem; text-align: center; }
        .sd-quiz-score h2 { font-size: 1.35rem; font-weight: 700; }
        .sd-quiz-score__meter { width: 9rem; aspect-ratio: 1; display: grid; place-items: center; }
        .sd-quiz-score__meter svg, .sd-quiz-score__meter strong { grid-area: 1 / 1; }
        .sd-quiz-score__meter svg { width: 100%; fill: none; stroke-width: 7; transform: rotate(-90deg); }
        .sd-quiz-score__track { stroke: #ddd6fe; }
        .dark .sd-quiz-score__track { stroke: #4e436b; }
        .sd-quiz-score__progress { stroke: #7461df; stroke-linecap: round; }
        @media (prefers-reduced-motion: no-preference) {
            .sd-quiz-score[open] { animation: sd-quiz-score-enter .32s ease-out both; }
            .sd-quiz-score[open] .sd-quiz-score__progress { animation: sd-quiz-score-fill .75s .10s ease-out both; }
        }
        @keyframes sd-quiz-score-enter { from { opacity: 0; transform: translateY(10px) scale(.96); } }
        @keyframes sd-quiz-score-fill { from { stroke-dasharray: 0 100; } }
        .sd-quiz-review { --review-line: #e2ddeb; --review-panel: #faf9fd; --review-answer: #f4f0ff; --review-muted: #575166; display: grid; gap: 1rem; }
        .dark .sd-quiz-review { --review-line: #3c3649; --review-panel: #211e28; --review-answer: #29223b; --review-muted: #c8bfd5; }
        .sd-quiz-review__card { min-width: 0; border: 1px solid var(--review-line); border-radius: 1rem; overflow: hidden; }
        .sd-quiz-review__head { padding: 1rem 1.25rem; background: var(--review-panel); display: grid; gap: .5rem; }
        .sd-quiz-review__meta { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; }
        .sd-quiz-review__number, .sd-quiz-review__label { font-size: .82rem; font-weight: 700; letter-spacing: .015em; }
        .sd-quiz-review__topic { font-size: .8125rem; color: var(--review-muted); }
        .sd-quiz-review__prompt { font-weight: 650; line-height: 1.5; overflow-wrap: anywhere; }
        .sd-quiz-review__body { border-top: 1px solid var(--review-line); display: grid; gap: .75rem; padding: 1rem 1.25rem; }
        .sd-quiz-review__compare { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; }
        .sd-quiz-review__answer { min-width: 0; border: 1px solid var(--review-line); background: var(--review-panel); border-radius: .65rem; padding: .85rem 1rem; }
        .sd-quiz-review__answer--reference { background: var(--review-answer); }
        .sd-quiz-review__label { color: var(--review-muted); margin-bottom: .35rem; }
        .sd-quiz-review__copy { line-height: 1.55; white-space: pre-line; overflow-wrap: anywhere; }
        .sd-quiz-review__feedback { padding: .7rem .9rem; border-inline-start: 2px solid #8d77d5; }
        @media (max-width: 740px) {
            .sd-quiz-review__compare { grid-template-columns: minmax(0, 1fr); }
            .sd-quiz-review__head, .sd-quiz-review__body { padding: .85rem; }
        }
    </style>
    <div class="grid gap-6">
        @if ($attempt === null)
            <x-filament::section heading="Build a quiz" description="Practice from your saved syllabus or your Library documents.">
                <label class="grid gap-2 mb-4">
                    <span class="font-medium">Question source</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="source">
                            <option value="syllabus">Saved syllabus</option>
                            <option value="library">Library documents</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                @error('source') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                @if ($subjects->isEmpty())
                    @if ($source === 'library')
                        <p>Add a subject first so your Library quiz has a place in your quiz history.</p>
                    @else
                        <p>No subjects with saved syllabus topics yet. Open Subjects, edit a subject, and save topics in its Syllabus tracker.</p>
                    @endif
                @else
                    <form wire:submit="generate" class="grid gap-5">
                        <label class="grid gap-2">
                            <span class="font-medium">Subject</span>
                            <x-filament::input.wrapper>
                                <x-filament::input.select wire:model.live="subjectId" required>
                                    <option value="0" disabled>Choose a subject</option>
                                    @foreach ($subjects as $subject)
                                        <option value="{{ $subject->id }}">{{ $subject->name }}</option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </label>
                        @error('subjectId') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                        @if ($source === 'library' && $subjectId > 0)
                            <fieldset wire:key="quiz-library-{{ $subjectId }}" class="grid gap-2">
                                <legend class="font-medium">Library documents (choose up to five)</legend>
                                <p class="text-sm">Generating sends short excerpts from the selected files to the quiz AI.</p>
                                <div class="grid max-h-56 gap-2 overflow-y-auto">
                                    @forelse ($availableResources as $resource)
                                        <label class="flex items-center gap-2" wire:key="quiz-resource-{{ $resource->id }}">
                                            <input type="checkbox" class="fi-checkbox-input" wire:model="resourceIds" value="{{ $resource->id }}">
                                            {{ $resource->original_name }}
                                        </label>
                                    @empty
                                        <p>No ready documents for this subject. Upload a document in Library, or use the saved syllabus.</p>
                                    @endforelse
                                </div>
                            </fieldset>
                            @error('resourceIds') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                            @error('resourceIds.*') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                        @endif
                        @if ($availableUnits->isNotEmpty())
                            <fieldset wire:key="quiz-units-{{ $subjectId }}" class="grid gap-2">
                                <legend class="font-medium">Units <span class="text-sm">(leave blank for all)</span></legend>
                                @foreach ($availableUnits as $unit)
                                    <label class="flex items-center gap-2">
                                        <input type="checkbox" class="fi-checkbox-input" wire:model="units" value="{{ $unit->id }}">
                                        {{ $unit->title }}
                                    </label>
                                @endforeach
                            </fieldset>
                        @endif
                        @error('units') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                        @error('units.*') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label class="grid gap-2">
                                <span class="font-medium">Questions <span class="text-sm">(max 25)</span></span>
                                <x-filament::input.wrapper>
                                    <x-filament::input.select wire:model="count">
                                        @foreach ($counts as $size)<option value="{{ $size }}">{{ $size }}</option>@endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                            </label>
                            <label class="grid gap-2">
                                <span class="font-medium">Level</span>
                                <x-filament::input.wrapper>
                                    <x-filament::input.select wire:model="level">
                                        @foreach ($levels as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                            </label>
                        </div>
                        @error('count') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                        @error('level') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                        <label class="grid gap-2">
                            <span class="font-medium">Question format</span>
                            <x-filament::input.wrapper>
                                <x-filament::input.select wire:model="format">
                                    @foreach ($formats as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </label>
                        <p class="text-sm">Short answers are graded by meaning, not by matching exact words.</p>
                        @error('format') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                        @if ($source === 'syllabus')
                            <label class="flex items-center gap-2">
                                <input type="checkbox" class="fi-checkbox-input" wire:model="focusMisses">
                                Prioritize topics I missed in recent quizzes
                            </label>
                        @endif
                        <div class="flex flex-wrap items-center gap-3">
                            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="generate">Generate quiz</x-filament::button>
                            <span wire:loading wire:target="generate" role="status">Writing questions…</span>
                        </div>
                        @error('generation') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                    </form>
                @endif
            </x-filament::section>
        @elseif ($showScore)
            <x-filament::section heading="Quiz submitted" description="Your results are ready.">
                <p>Your answers are saved.</p>
            </x-filament::section>

            @php
                $percent = (int) round($attempt->score / max(1, count($questions)) * 100);
            @endphp
            <dialog wire:key="quiz-score-{{ $attempt->id }}" x-data x-init="if (!$el.open) $el.showModal()"
                x-on:cancel.prevent aria-labelledby="quiz-score-heading" aria-describedby="quiz-score-value"
                class="sd-quiz-score">
                <div class="sd-quiz-score__content">
                    <h2 id="quiz-score-heading">Quiz complete</h2>
                    <div class="sd-quiz-score__meter">
                        <svg aria-hidden="true" viewBox="0 0 120 120">
                            <circle class="sd-quiz-score__track" cx="60" cy="60" r="52" />
                            <circle class="sd-quiz-score__progress" cx="60" cy="60" r="52" pathLength="100"
                                stroke-dasharray="{{ $percent }} 100" />
                        </svg>
                        <strong id="quiz-score-value">Score: {{ $attempt->score }} / {{ count($questions) }}</strong>
                    </div>
                    <p>{{ $percent }}% correct</p>
                    <x-filament::button type="button" autofocus wire:click="revealAnswers"
                        wire:loading.attr="disabled" wire:target="revealAnswers">
                        Review answers
                    </x-filament::button>
                </div>
            </dialog>
        @else
            <x-filament::section :heading="$attempt->subject->name" :description="$levels[$attempt->level].' · '.count($questions).' questions'">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="font-semibold" aria-live="polite">{{ $submitted ? 'Score: '.$attempt->score.' / '.count($questions) : ($reasoning ? 'Explain each answer in your own words. AI grades the meaning.' : ($fillBlank ? 'Type an answer for each blank.' : 'Choose one answer per question.')) }}</p>
                    <x-filament::button color="gray" wire:click="newQuiz" type="button">New quiz</x-filament::button>
                </div>
                @if ($submitted)
                    <div class="sd-quiz-review" wire:key="quiz-review-{{ $attempt->id }}">
                        @foreach ($questions as $i => $q)
                            @php
                                $answer = $answers[$i] ?? null;
                                $correct = \App\Models\QuizAttempt::isCorrect($q, $answer);
                            @endphp
                            <article class="sd-quiz-review__card" aria-labelledby="quiz-question-{{ $i }}">
                                <header class="sd-quiz-review__head">
                                    <div class="sd-quiz-review__meta">
                                        <h3 class="sd-quiz-review__number" id="quiz-question-{{ $i }}">Question {{ $i + 1 }}</h3>
                                        <x-filament::badge :color="$correct ? 'success' : 'danger'">
                                            {{ $correct ? 'Correct' : ($reasoning ? 'Incorrect' : 'Needs review') }}
                                        </x-filament::badge>
                                    </div>
                                    <p class="sd-quiz-review__prompt">{{ $q['prompt'] }}</p>
                                    <p class="sd-quiz-review__topic">{{ $q['unit_title'] }} / {{ $q['topic_title'] }}</p>
                                </header>
                                <div class="sd-quiz-review__body">
                                    <div class="sd-quiz-review__compare">
                                        <section class="sd-quiz-review__answer">
                                            <h4 class="sd-quiz-review__label">Your answer</h4>
                                            <p class="sd-quiz-review__copy">{{ ($reasoning || $fillBlank) ? ($answer ?? 'Not answered') : ($q['options'][$answer] ?? 'Not answered') }}</p>
                                        </section>
                                        <section class="sd-quiz-review__answer sd-quiz-review__answer--reference">
                                            <h4 class="sd-quiz-review__label">{{ $reasoning ? 'AI reference answer' : ($fillBlank ? 'Accepted answers' : 'Correct answer') }}</h4>
                                            <p class="sd-quiz-review__copy">{{ $reasoning ? $q['explanation'] : ($fillBlank ? implode('; ', $q['accepted_answers']) : $q['options'][$q['correct_index']]) }}</p>
                                        </section>
                                    </div>
                                    <section class="sd-quiz-review__feedback">
                                        <h4 class="sd-quiz-review__label">{{ $reasoning ? 'AI feedback' : 'Explanation' }}</h4>
                                        <p class="sd-quiz-review__copy">{{ $reasoning ? $q['grade']['feedback'] : $q['explanation'] }}</p>
                                    </section>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @else
                    <form wire:submit="submitQuiz" class="grid gap-4" wire:key="quiz-attempt-{{ $attempt->id }}">
                        @foreach ($questions as $i => $q)
                            <fieldset class="min-w-0 rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                                <legend class="px-2 font-semibold">Question {{ $i + 1 }}</legend>
                                <p class="mb-3 whitespace-pre-line">{{ $q['prompt'] }}</p>
                                @if ($reasoning)
                                    <label class="grid gap-2">
                                        <span>Your answer</span>
                                        <textarea class="fi-input rounded-lg border border-gray-300 px-3 py-2 dark:border-gray-700" rows="3" maxlength="600" wire:model="answers.{{ $i }}" required></textarea>
                                    </label>
                                @elseif ($fillBlank)
                                    <label class="grid gap-2">
                                        <span>Your answer</span>
                                        <x-filament::input.wrapper>
                                            <x-filament::input type="text" wire:model="answers.{{ $i }}" maxlength="200" autocomplete="off" required />
                                        </x-filament::input.wrapper>
                                    </label>
                                @else
                                    <div class="grid gap-2">
                                        @foreach ($q['options'] as $j => $option)
                                            <label class="flex items-start gap-2 rounded-lg border border-gray-200 px-3 py-2 dark:border-gray-700">
                                                <input type="radio" class="mt-1" wire:model="answers.{{ $i }}" name="quiz-answer-{{ $i }}" value="{{ $j }}">
                                                <span>{{ $option }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                @endif
                            </fieldset>
                        @endforeach
                        @error('answers') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                        <div>
                            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="submitQuiz">Submit answers</x-filament::button>
                            @if ($reasoning)
                                <p wire:loading wire:target="submitQuiz" role="status">AI is grading your answers.</p>
                            @endif
                        </div>
                    </form>
                @endif
            </x-filament::section>
        @endif
        <x-filament::section heading="Recent quizzes">
            <ul class="grid gap-2">
                @forelse ($history as $entry)
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-200 px-3 py-2 dark:border-gray-700">
                        <span>{{ $entry->subject->name }} · {{ $formatLabels[$entry->format()] }} · {{ $levels[$entry->level] }} · {{ $entry->submitted_at ? $entry->score.'/'.count($entry->questions) : 'Not submitted' }} · {{ $entry->created_at->format('d M H:i') }}</span>
                        <x-filament::button color="gray" size="sm" type="button" wire:click="openAttempt({{ $entry->id }})">{{ $entry->submitted_at ? 'Review' : 'Open quiz' }}</x-filament::button>
                    </li>
                @empty
                    <li>Your quizzes will appear here after you generate one.</li>
                @endforelse
            </ul>
        </x-filament::section>
    </div>
</x-filament-panels::page>
