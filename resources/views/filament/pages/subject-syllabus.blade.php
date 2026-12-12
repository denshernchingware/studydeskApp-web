<x-filament-panels::page>
    {{ $this->content }}

    <x-filament::section heading="Syllabus tracker">
        <div class="space-y-5">
            <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                <p class="text-sm">Subject progress</p>
                <p class="text-xl font-semibold">
                    {{ $syllabus['percent'] === null ? 'No topics yet' : $syllabus['percent'].'%' }}
                </p>
                <p class="text-sm">{{ $syllabus['completed'] }} of {{ $syllabus['total'] }} topics complete. This does not change attendance settings.</p>
            </div>

            @foreach ($syllabus['units'] as $unit)
                <div class="space-y-2 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                    <h3 class="font-semibold">{{ $unit['title'] }} · {{ $unit['percent'] }}%</h3>
                    <p class="text-sm">{{ $unit['completed'] }} of {{ $unit['total'] }} topics complete</p>
                    @foreach ($unit['topics'] as $topic)
                        <div wire:key="syllabus-topic-{{ $topic['id'] }}" class="flex flex-wrap items-center justify-between gap-2">
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" @checked($topic['completed'])
                                    wire:change="setSyllabusTopicComplete({{ $topic['id'] }}, $event.target.checked)"
                                    wire:loading.attr="disabled" wire:target="setSyllabusTopicComplete">
                                {{ $topic['title'] }}
                            </label>
                            <label class="flex items-center gap-2 text-sm">
                                <span>Study minutes</span>
                                <input type="number" min="1" max="6000" step="1" placeholder="Optional" value="{{ $topic['minutes'] }}"
                                    class="w-24 rounded border border-gray-300 px-2 py-1 dark:border-gray-700 dark:bg-gray-900"
                                    wire:change="setSyllabusTopicMinutes({{ $topic['id'] }}, $event.target.value)">
                            </label>
                            @error('topicMinutes.'.$topic['id']) <span class="text-sm text-danger-600">{{ $message }}</span> @enderror
                        </div>
                    @endforeach
                </div>
            @endforeach

            <details class="space-y-3" @if ($syllabus['total'] === 0 || filled($syllabusDraft) || $errors->any()) open @endif>
                <summary class="cursor-pointer font-semibold">Import or add syllabus topics</summary>
                <p class="text-sm">Paste syllabus text or upload a UTF-8 .txt file. Create AI preview sends that text to the configured AI provider. Nothing is saved until you approve the draft.</p>
                <label class="grid gap-1 text-sm">
                    Syllabus text
                    <textarea wire:model="syllabusText" rows="6" class="block w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-gray-700 dark:bg-gray-900"></textarea>
                </label>
                <label class="grid gap-1 text-sm">
                    Or attach a .txt file (up to 32 KB)
                    <input type="file" accept=".txt,text/plain" wire:model="syllabusFile">
                </label>
                @error('syllabusText') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                @error('syllabusFile') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                <x-filament::button type="button" wire:click="previewSyllabus" wire:loading.attr="disabled" wire:target="previewSyllabus,syllabusFile">
                    Create AI preview
                </x-filament::button>
                <span wire:loading wire:target="previewSyllabus" class="text-sm">Reading syllabus...</span>

                <label class="grid gap-1 text-sm">
                    Review or edit draft
                    <span>Use a line starting with <code># </code> for each unit and <code>- </code> for each topic. Existing checkmarks are kept. A renamed entry is added as new; old entries are not deleted.</span>
                    <textarea wire:model.live.blur="syllabusDraft" rows="10" class="block w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-gray-700 dark:bg-gray-900"
                        placeholder="# Unit I: Statistics&#10;- Types of data&#10;- Charts and graphs"></textarea>
                </label>
                @error('syllabusDraft') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                @error('units') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                @error('units.*') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                @if ($syllabusChanges !== null)
                    <p class="text-sm">New topics: {{ $syllabusChanges['new'] }} · Already saved: {{ $syllabusChanges['existing'] }} · Existing topics kept outside this draft: {{ $syllabusChanges['kept_outside_draft'] }}</p>
                @endif
                <x-filament::button type="button" wire:click="saveSyllabusDraft" wire:loading.attr="disabled" wire:target="previewSyllabus,saveSyllabusDraft">
                    Save approved topics
                </x-filament::button>
            </details>
        </div>
    </x-filament::section>
</x-filament-panels::page>
