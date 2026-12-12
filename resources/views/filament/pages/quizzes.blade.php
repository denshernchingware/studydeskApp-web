<x-filament-panels::page>
    <div class="grid gap-6">
        @if ($attempt === null)
            <x-filament::section heading="Build a quiz" description="Test what you remember from your saved syllabus.">
                @if ($subjects->isEmpty())
                    <p>No subjects with saved syllabus topics yet. Open Subjects, edit a subject, and save topics in its Syllabus tracker.</p>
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
                                <span class="font-medium">Questions</span>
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
                        <label class="flex items-center gap-2">
                            <input type="checkbox" class="fi-checkbox-input" wire:model="focusMisses">
                            Prioritize topics I missed in recent quizzes
                        </label>
                        <div class="flex flex-wrap items-center gap-3">
                            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="generate">Generate quiz</x-filament::button>
                            <span wire:loading wire:target="generate" role="status">Writing questions…</span>
                        </div>
                        @error('generation') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                    </form>
                @endif
            </x-filament::section>
        @else
            <x-filament::section :heading="$attempt->subject->name" :description="$levels[$attempt->level].' · '.count($questions).' questions'">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="font-semibold" aria-live="polite">{{ $submitted ? 'Score: '.$attempt->score.' / '.count($questions) : 'Choose one answer per question.' }}</p>
                    <x-filament::button color="gray" wire:click="newQuiz" type="button">New quiz</x-filament::button>
                </div>
                <form wire:submit="submitQuiz" class="grid gap-4" wire:key="quiz-attempt-{{ $attempt->id }}">
                    @foreach ($questions as $i => $q)
                        <fieldset class="min-w-0 rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                            <legend class="px-2 font-semibold">Question {{ $i + 1 }}</legend>
                            <p class="mb-3 whitespace-pre-line">{{ $q['prompt'] }}</p>
                            <div class="grid gap-2">
                                @foreach ($q['options'] as $j => $option)
                                    @if ($submitted)
                                        <p>{{ chr(65 + $j) }}. {{ $option }}{{ $j === $q['correct_index'] ? ' (Correct answer)' : '' }}{{ $j === $answers[$i] ? ' (Your answer)' : '' }}</p>
                                    @else
                                        <label class="flex items-start gap-2 rounded-lg border border-gray-200 px-3 py-2 dark:border-gray-700">
                                            <input type="radio" class="mt-1" wire:model="answers.{{ $i }}" name="quiz-answer-{{ $i }}" value="{{ $j }}">
                                            <span>{{ $option }}</span>
                                        </label>
                                    @endif
                                @endforeach
                            </div>
                            @if ($submitted)
                                <p class="mt-3 font-semibold">{{ $answers[$i] === $q['correct_index'] ? 'Correct' : 'Needs review' }} · {{ $q['unit_title'] }} / {{ $q['topic_title'] }}</p>
                                <p class="mt-1">{{ $q['explanation'] }}</p>
                            @endif
                        </fieldset>
                    @endforeach
                    @unless ($submitted)
                        @error('answers') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                        <div><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="submitQuiz">Submit answers</x-filament::button></div>
                    @endunless
                </form>
            </x-filament::section>
        @endif
        <x-filament::section heading="Recent quizzes">
            <ul class="grid gap-2">
                @forelse ($history as $entry)
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-200 px-3 py-2 dark:border-gray-700">
                        <span>{{ $entry->subject->name }} · {{ $levels[$entry->level] }} · {{ $entry->submitted_at ? $entry->score.'/'.count($entry->questions) : 'Not submitted' }} · {{ $entry->created_at->format('d M H:i') }}</span>
                        <x-filament::button color="gray" size="sm" type="button" wire:click="openAttempt({{ $entry->id }})">{{ $entry->submitted_at ? 'Review' : 'Open quiz' }}</x-filament::button>
                    </li>
                @empty
                    <li>Your quizzes will appear here after you generate one.</li>
                @endforelse
            </ul>
        </x-filament::section>
    </div>
</x-filament-panels::page>
