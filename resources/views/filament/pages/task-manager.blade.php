<x-filament-panels::page>
    <style>
        .sd-tasks { --task-line:#e0d9eb; --task-bg:#f8f6fc; --task-card:#fff; --task-muted:#625870; --task-accent:#7754cc; display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); align-items:start; gap:1rem; }
        .dark .sd-tasks { --task-line:#40364e; --task-bg:#201a2a; --task-card:#19151f; --task-muted:#c7bbd3; --task-accent:#b79bea; }
        .sd-tasks__lane { min-width:0; border:1px solid var(--task-line); padding:1rem; border-radius:1rem; background:var(--task-bg); display:grid; gap:1rem; min-height:17rem; align-content:start; }
        .sd-tasks__lane[data-drop="true"] { outline:2px dashed var(--task-accent); outline-offset:-5px; }
        .sd-tasks__head { display:flex; justify-content:space-between; align-items:flex-start; gap:.5rem; }
        .sd-tasks__head h2 { font-size:1.15rem; font-weight:750; }
        .sd-tasks__hint { color:var(--task-muted); font-size:.82rem; }
        .sd-tasks__group { display:grid; gap:.55rem; }
        .sd-tasks__group h3 { font-size:.86rem; font-weight:700; }
        .sd-tasks__card { border:1px solid var(--task-line); display:grid; gap:.45rem; border-radius:.7rem; background:var(--task-card); padding:.8rem; min-width:0; }
        .sd-tasks__card[draggable=true] { cursor:grab; }
        .sd-tasks__card h4 { font-weight:650; overflow-wrap:anywhere; }
        .sd-tasks__row { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.4rem; }
        .sd-tasks__actions { display:flex; align-items:center; gap:.5rem; flex-wrap:wrap; }
        .sd-tasks__empty { border:1px dashed var(--task-line); border-radius:.65rem; color:var(--task-muted); text-align:center; padding:1.5rem .65rem; }
        @media(max-width:760px) { .sd-tasks { grid-template-columns:minmax(0,1fr); } .sd-tasks__lane { min-height:0; } }
    </style>
    <div class="sd-tasks" x-data="{ activeTask: null, overDone: false }">
        <section class="sd-tasks__lane" aria-labelledby="sd-tasks-open">
            <header class="sd-tasks__head">
                <div><h2 id="sd-tasks-open">To do</h2><p class="sd-tasks__hint">Highest priority first, then due date.</p></div>
                <x-filament::badge color="gray">{{ $openCount }}</x-filament::badge>
            </header>
            @if ($openCount === 0)
                <p class="sd-tasks__empty">No open tasks. Add one to get started.</p>
            @endif
            @foreach ($groups as $priority)
                @if ($open->has($priority->value))
                    <section class="sd-tasks__group" wire:key="todo-priority-{{ $priority->value }}">
                        <div class="sd-tasks__row">
                            <h3>{{ $priority->label() }}</h3>
                            <x-filament::badge :color="$priority->color()">{{ $priority->guidance() }}</x-filament::badge>
                        </div>
                        @foreach ($open[$priority->value] as $task)
                            <article class="sd-tasks__card" wire:key="todo-task-{{ $task->id }}" draggable="true"
                                x-on:dragstart="activeTask = {{ $task->id }}; $event.dataTransfer.effectAllowed = 'move'; $event.dataTransfer.setData('text/plain', String(activeTask))"
                                x-on:dragend="activeTask = null; overDone = false">
                                <h4>{{ $task->title }}</h4>
                                <div class="sd-tasks__row">
                                    <time class="sd-tasks__hint" datetime="{{ $task->due_at->toIso8601String() }}">Due {{ $task->due_at->format('D, j M Y · H:i') }}</time>
                                    @if ($task->due_at->isPast())
                                        <x-filament::badge color="danger">Overdue</x-filament::badge>
                                    @endif
                                </div>
                                <div class="sd-tasks__actions">
                                    @if ($task->catch_up_attendance_id === null)
                                        <x-filament::button type="button" size="sm" color="gray" wire:click="startEditing({{ $task->id }})">Edit</x-filament::button>
                                    @else
                                        <x-filament::button :href="\App\Filament\Pages\StudyReplan::getUrl()" tag="a" size="sm" color="gray">Replan</x-filament::button>
                                    @endif
                                    <x-filament::button type="button" size="sm" color="danger" wire:click="mountAction('deleteTask', { taskId: {{ $task->id }} })" wire:loading.attr="disabled">Delete</x-filament::button>
                                    <x-filament::button type="button" size="sm" wire:click="completeTask({{ $task->id }})" wire:loading.attr="disabled">Mark done</x-filament::button>
                                </div>
                            </article>
                        @endforeach
                    </section>
                @endif
            @endforeach
        </section>

        <section class="sd-tasks__lane" aria-labelledby="sd-tasks-done" x-bind:data-drop="overDone"
            x-on:dragover="if (activeTask !== null) { $event.preventDefault(); overDone = true; $event.dataTransfer.dropEffect = 'move'; }"
            x-on:dragleave="if (!$el.contains($event.relatedTarget)) overDone = false"
            x-on:drop.prevent="if (activeTask !== null) $wire.completeTask(activeTask); activeTask = null; overDone = false">
            <header class="sd-tasks__head">
                <div><h2 id="sd-tasks-done">Done</h2><p class="sd-tasks__hint">Drop a task here to complete it.</p></div>
                <x-filament::badge color="success">{{ $doneCount }}</x-filament::badge>
            </header>
            @if ($doneCount === 0)
                <p class="sd-tasks__empty">Completed tasks will appear here.</p>
            @endif
            @foreach ($groups as $priority)
                @if ($done->has($priority->value))
                    <section class="sd-tasks__group" wire:key="done-priority-{{ $priority->value }}">
                        <h3>{{ $priority->label() }}</h3>
                        @foreach ($done[$priority->value] as $task)
                            <article class="sd-tasks__card" wire:key="done-task-{{ $task->id }}">
                                <h4>{{ $task->title }}</h4>
                                <p class="sd-tasks__hint">Due {{ $task->due_at->format('D, j M Y · H:i') }} · Done {{ $task->completed_at->format('j M Y · H:i') }}</p>
                                <div class="sd-tasks__actions">
                                    <x-filament::button type="button" size="sm" color="gray" wire:click="reopenTask({{ $task->id }})" wire:loading.attr="disabled">Move back to To do</x-filament::button>
                                    <x-filament::button type="button" size="sm" color="danger" wire:click="mountAction('deleteTask', { taskId: {{ $task->id }} })" wire:loading.attr="disabled">Delete</x-filament::button>
                                </div>
                            </article>
                        @endforeach
                    </section>
                @endif
            @endforeach
        </section>
    </div>
</x-filament-panels::page>
