<x-filament-panels::page>
    @if ($activeSemester === null)
        <x-filament::section heading="Choose an active semester">
            <p>Choose an active semester before asking the Study Advisor about your subjects, attendance, or exams.</p>
        </x-filament::section>
    @else
        <style>
            .sd-chat { --chat-muted:#667085; --chat-surface:#fff; --chat-border:#d8dce3; --chat-bubble:#eef0f4; --chat-ink:#1d2433; display:flex; flex-direction:column; gap:1rem; min-height:24rem; height:min(46rem, calc(100dvh - 12rem)); width:min(100%, 50rem); margin-inline:auto; color:var(--chat-ink); }
            .dark .sd-chat { --chat-muted:#a7afbe; --chat-surface:#252831; --chat-border:#414653; --chat-bubble:#30343f; --chat-ink:#f3f4f6; }
            .sd-chat--empty { justify-content:center; padding-bottom:clamp(0rem, 8dvh, 5rem); }
            .sd-chat__greeting { text-align:center; margin-bottom:.4rem; }
            .sd-chat__greeting h2 { margin:0 0 .5rem; font-size:clamp(1.7rem, 5vw, 2.55rem); line-height:1.15; font-weight:650; letter-spacing:-.035em; }
            .sd-chat__hint { color:var(--chat-muted); font-size:.82rem; }
            .sd-chat__log { flex:1 1 auto; min-height:0; overflow-y:auto; overscroll-behavior:contain; padding:.25rem .4rem 1rem; }
            .sd-chat--empty:not(.sd-chat--sending) .sd-chat__log, .sd-chat--sending .sd-chat__greeting { display:none; }
            .sd-chat__dots { display:flex; gap:.25rem; align-items:center; min-height:1.2rem; }
            .sd-chat__dots i { width:.36rem; height:.36rem; border-radius:50%; background:var(--chat-muted); animation:sd-chat-pulse 1.15s infinite ease-in-out; }
            .sd-chat__dots i:nth-child(2) { animation-delay:.13s; }
            .sd-chat__dots i:nth-child(3) { animation-delay:.26s; }
            .sd-chat__pending:has(.sd-chat__partial:not(:empty)) .sd-chat__dots { display:none; }
            .sd-chat__markdown { overflow-wrap:anywhere; line-height:1.6; }
            .sd-chat__markdown strong { font-weight:700; }
            .sd-chat__markdown p + p, .sd-chat__markdown ul, .sd-chat__markdown ol, .sd-chat__markdown pre, .sd-chat__markdown h2, .sd-chat__markdown h3 { margin-block:.65rem; }
            .sd-chat__markdown ul, .sd-chat__markdown ol { padding-inline-start:1.4rem; }
            .sd-chat__markdown ul { list-style:disc; }
            .sd-chat__markdown ol { list-style:decimal; }
            .sd-chat__markdown pre { overflow:auto; white-space:pre-wrap; }
            @keyframes sd-chat-pulse { 0%, 75%, 100% { opacity:.35; transform:translateY(0); } 35% { opacity:1; transform:translateY(-.2rem); } }
            @media (prefers-reduced-motion:reduce) { .sd-chat__dots i { animation:none; } }
            .sd-chat__turn { display:grid; gap:1rem; margin-block:1.35rem; }
            .sd-chat__bubble { min-width:0; }
            .sd-chat__bubble--user { justify-self:end; max-width:min(88%, 36rem); border-radius:1.15rem 1.15rem .3rem 1.15rem; background:var(--chat-bubble); padding:.65rem .95rem; }
            .sd-chat__bubble--advisor { max-width:100%; padding:.25rem 0 .6rem; }
            .sd-chat__byline { color:var(--chat-muted); font-size:.75rem; font-weight:600; margin-bottom:.25rem; }
            .sd-chat__message { white-space:pre-wrap; overflow-wrap:anywhere; line-height:1.55; }
            .sd-chat__form { flex:none; }
            .sd-chat__documents { display:flex; flex-wrap:wrap; gap:.4rem; margin:0 0 .45rem; }
            .sd-chat__document { display:inline-flex; align-items:center; gap:.35rem; max-width:100%; border:1px solid var(--chat-border); border-radius:.65rem; background:var(--chat-bubble); padding:.3rem .45rem; font-size:.8rem; }
            .sd-chat__document-name { min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
            .sd-chat__document-remove { display:grid; place-items:center; width:1.5rem; height:1.5rem; flex:none; border-radius:.3rem; color:var(--chat-muted); }
            .sd-chat__document-remove:hover { background:var(--chat-surface); color:var(--chat-ink); }
            .sd-chat__mention { position:absolute; z-index:25; bottom:calc(100% + .4rem); inset-inline:0; width:min(100%, 30rem); max-height:min(18rem, 35dvh); overflow-y:auto; overscroll-behavior:contain; background:var(--chat-surface); border:1px solid var(--chat-border); border-radius:.85rem; box-shadow:0 8px 24px #0002; padding:.35rem; }
            .sd-chat__mention-heading { padding:.45rem .5rem; font-size:.75rem; font-weight:600; color:var(--chat-muted); }
            .sd-chat__mention-option { display:flex; align-items:center; text-align:left; gap:.65rem; width:100%; min-height:2.6rem; border-radius:.5rem; padding:.45rem .55rem; }
            .sd-chat__mention-option:not(:disabled):hover, .sd-chat__mention-option[aria-selected="true"] { background:var(--chat-bubble); }
            .sd-chat__mention-option:disabled { opacity:.6; cursor:not-allowed; }
            .sd-chat__mention-kind { font-size:.68rem; font-weight:650; color:var(--chat-muted); flex:none; }
            .sd-chat__mention-label { min-width:0; flex:1; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:.86rem; }
            .sd-chat__mention-status { font-size:.72rem; color:var(--chat-muted); flex:none; }
            .sd-chat__composer { position:relative; background:var(--chat-surface); border:1px solid var(--chat-border); border-radius:1.35rem; padding:.7rem .8rem .55rem; }
            .sd-chat__composer:focus-within { border-color:#806af2; outline:2px solid #806af244; }
            .sd-chat__input { display:block; width:100%; min-height:3rem; max-height:8rem; resize:none; field-sizing:content; color:inherit; background:transparent; border:0; outline:0; padding:.25rem .3rem; }
            .sd-chat__input::placeholder { color:var(--chat-muted); }
            .sd-chat__controls { display:flex; gap:.65rem; align-items:center; justify-content:space-between; padding:.3rem .1rem 0; }
            .sd-chat__send { display:grid; place-items:center; width:2.5rem; height:2.5rem; flex:none; border-radius:100%; border:0; background:#6658d3; color:#fff; cursor:pointer; }
            .sd-chat__send:focus-visible { outline:2px solid #806af2; outline-offset:3px; }
            .sd-chat__send:disabled { opacity:.5; cursor:not-allowed; }
            .sd-chat__footnote { color:var(--chat-muted); margin-top:.55rem; font-size:.75rem; text-align:center; }
            .sd-chat__error { color:#b42318; font-size:.85rem; padding:.4rem .3rem 0; }
            .dark .sd-chat__error { color:#fda29b; }
            @media(max-width:40rem), (max-width:65rem) and (pointer:coarse) {
                .sd-chat-shell.sd-chat-shell { gap:.55rem; }
                .sd-chat-shell .sd-chat { height:var(--sd-chat-available, calc(100dvh - 10rem)); min-height:0; gap:.5rem; }
                .sd-chat--empty { justify-content:space-between; padding-bottom:0; }
                .sd-chat__greeting { flex:1; min-height:0; display:flex; flex-direction:column; justify-content:center; margin:0; padding-inline:.4rem; overflow:auto; }
                .sd-chat__greeting h2 { font-size:clamp(1.35rem, 5vw, 1.8rem); }
                .sd-chat__input { min-height:2.25rem; max-height:min(7rem, 26dvh); font-size:1rem; }
                .sd-chat__composer { padding:.4rem .6rem .35rem; }
                .sd-chat__controls { padding-top:.15rem; }
                .sd-chat__form { padding-bottom:env(safe-area-inset-bottom, 0px); }
                .sd-chat__footnote { margin-top:.3rem; }
                .sd-chat__keys { display:none; }
            }
            .sd-chat-shell { --history-border:#d8dce3; --history-surface:#fff; --history-hover:#eef0f4; display:flex; flex-direction:column; gap:1rem; position:relative; }
            .dark .sd-chat-shell { --history-border:#414653; --history-surface:#252831; --history-hover:#30343f; }
            .sd-chat-shell__toolbar { display:flex; justify-content:flex-end; gap:.5rem; }
            .sd-chat-shell__main { display:flex; align-items:stretch; gap:1rem; min-width:0; }
            .sd-chat-shell .sd-chat { flex:1 1 auto; min-width:0; }
            .sd-chat-history { flex:0 0 min(16rem, 29%); min-width:0; background:var(--history-surface); border:1px solid var(--history-border); border-radius:1rem; padding:.8rem; height:min(46rem, calc(100dvh - 13rem)); overflow-y:auto; }
            .sd-chat-history__heading { display:flex; align-items:center; justify-content:space-between; gap:.75rem; margin-bottom:.6rem; }
            .sd-chat-history h2 { margin:0; font-weight:650; font-size:.91rem; }
            .sd-chat-history__close { display:none; }
            .sd-chat-history__entry { display:block; width:100%; border-radius:.55rem; text-align:left; padding:.45rem .55rem; font-size:.86rem; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
            .sd-chat-history__entry:hover, .sd-chat-history__entry[aria-current="page"] { background:var(--history-hover); }
            .sd-chat-history__entry:focus-visible { outline:2px solid #806af2; outline-offset:-2px; }
            .sd-chat-history__empty { padding:.3rem 0; font-size:.82rem; }
            @media(max-width:65rem) {
                .sd-chat-history { position:fixed; inset:0; z-index:100; width:100%; height:100dvh; border:0; border-radius:0; overflow-y:auto; overscroll-behavior:contain; padding:max(.85rem, env(safe-area-inset-top)) max(1rem, env(safe-area-inset-right)) max(1rem, env(safe-area-inset-bottom)) max(1rem, env(safe-area-inset-left)); }
                .sd-chat-history h2 { font-size:1.15rem; }
                .sd-chat-history__entry { font-size:1rem; padding:.75rem .65rem; min-height:2.75rem; }
                .sd-chat-history__close { display:grid; place-items:center; width:2.75rem; height:2.75rem; flex:none; border-radius:50%; background:var(--history-hover); font-size:1.6rem; line-height:1; }
                .sd-chat-history__close:focus-visible { outline:2px solid #806af2; outline-offset:2px; }
            }
        </style>
        <div class="sd-chat-shell" wire:ignore.self x-data="{
                compact: window.matchMedia('(max-width: 65rem)').matches,
                historyOpen: !window.matchMedia('(max-width: 65rem)').matches,
                viewport: null, breakpoint: null, onResize: null, onBreakpoint: null, frame: null,
                init() {
                    this.viewport = window.visualViewport;
                    this.breakpoint = window.matchMedia('(max-width: 65rem)');
                    this.onResize = () => {
                        cancelAnimationFrame(this.frame);
                        this.frame = requestAnimationFrame(() => {
                            const { bottom } = this.$refs.toolbar.getBoundingClientRect();
                            const viewportBottom = this.viewport ? this.viewport.height + this.viewport.offsetTop : window.innerHeight;
                            this.$el.style.setProperty('--sd-chat-available', Math.max(152, viewportBottom - bottom - 26) + 'px');
                        });
                    };
                    this.onBreakpoint = (event) => {
                        this.compact = event.matches;
                        this.historyOpen = !this.compact;
                        this.onResize();
                    };
                    this.breakpoint.addEventListener('change', this.onBreakpoint);
                    window.addEventListener('resize', this.onResize);
                    this.viewport?.addEventListener('resize', this.onResize);
                    this.viewport?.addEventListener('scroll', this.onResize);
                    this.$nextTick(this.onResize);
                },
                destroy() {
                    this.breakpoint?.removeEventListener('change', this.onBreakpoint);
                    window.removeEventListener('resize', this.onResize);
                    this.viewport?.removeEventListener('resize', this.onResize);
                    this.viewport?.removeEventListener('scroll', this.onResize);
                    cancelAnimationFrame(this.frame);
                },
                toggleHistory() {
                    if (this.historyOpen) { this.closeHistory(); return; }
                    this.historyOpen = true;
                    if (this.compact) this.$nextTick(() => this.$refs.historyClose.focus({ preventScroll: true }));
                },
                closeHistory() {
                    this.historyOpen = false;
                    this.$nextTick(() => this.$refs.historyToggle.focus({ preventScroll: true }));
                }
            }"
            x-on:keydown.escape="if (historyOpen) closeHistory()">
            <div class="sd-chat-shell__toolbar" x-ref="toolbar">
                <x-filament::button type="button" wire:click="startNewChat"
                    wire:loading.attr="disabled" wire:target="sendQuestion">New chat</x-filament::button>
                <x-filament::button type="button" color="gray" x-ref="historyToggle"
                    x-on:click="toggleHistory()" x-bind:aria-expanded="historyOpen.toString()"
                    aria-controls="sd-advisor-history">History</x-filament::button>
            </div>

            <div class="sd-chat-shell__main">
        <div @class(['sd-chat', 'sd-chat--empty' => $turns === []])
            wire:loading.class="sd-chat--sending" wire:target="sendQuestion"
            x-data="{
                observer: null, mentionOpen: false, mentionResults: [], mentionIndex: -1,
                mentionLoading: false, mentionTimer: null, mentionRequest: 0, selectingDocument: false,
                mentionStart: 0, mentionEnd: 0,
                destroy() { this.observer?.disconnect(); clearTimeout(this.mentionTimer); },
                closeMentions() {
                    clearTimeout(this.mentionTimer); this.mentionRequest++;
                    this.mentionOpen = false; this.mentionLoading = false; this.mentionResults = []; this.mentionIndex = -1;
                },
                updateMentions() {
                    const input = this.$refs.composer;
                    const prefix = input.value.slice(0, input.selectionStart);
                    const match = prefix.match(/(?:^|\s)@([^\n@]*)$/);
                    if (!match || input.selectionStart !== input.selectionEnd) { this.closeMentions(); return; }
                    const query = match[1];
                    this.mentionStart = prefix.lastIndexOf('@'); this.mentionEnd = input.selectionStart;
                    clearTimeout(this.mentionTimer);
                    const request = ++this.mentionRequest;
                    this.mentionOpen = true; this.mentionLoading = true; this.mentionResults = []; this.mentionIndex = -1;
                    this.mentionTimer = setTimeout(async () => {
                        try {
                            const results = await this.$wire.searchDocuments(query);
                            if (request !== this.mentionRequest) return;
                            this.mentionResults = results;
                            this.mentionIndex = results.findIndex(item => item.ready);
                        } catch {
                            if (request === this.mentionRequest) this.mentionResults = [];
                        } finally {
                            if (request === this.mentionRequest) this.mentionLoading = false;
                        }
                    }, query ? 180 : 0);
                },
                moveMention(direction) {
                    const count = this.mentionResults.length;
                    if (!count) return;
                    let index = this.mentionIndex;
                    for (let step = 0; step &lt; count; step++) {
                        index = (index + direction + count) % count;
                        if (this.mentionResults[index].ready) {
                            this.mentionIndex = index;
                            this.$nextTick(() => this.$refs.mentionList?.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' }));
                            return;
                        }
                    }
                },
                async chooseMention(item) {
                    if (!item?.ready || this.selectingDocument) return;
                    const input = this.$refs.composer;
                    const start = this.mentionStart; const end = this.mentionEnd;
                    const draft = input.value.slice(0, start) + input.value.slice(end);
                    this.selectingDocument = true; this.closeMentions();
                    try {
                        const selected = await this.$wire.selectDocument(item.id, draft);
                        if (selected) {
                            const composer = this.$refs.composer;
                            composer.value = draft;
                            composer.setSelectionRange(start, start);
                            composer.dispatchEvent(new Event('input', { bubbles: true }));
                            this.closeMentions();
                        }
                    } finally {
                        this.selectingDocument = false;
                        this.$nextTick(() => this.$refs.composer.focus({ preventScroll: true }));
                    }
                },
                composerKey(event) {
                    if (event.isComposing || event.keyCode === 229) return;
                    if (this.mentionOpen) {
                        if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); this.closeMentions(); return; }
                        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                            event.preventDefault(); this.moveMention(event.key === 'ArrowDown' ? 1 : -1); return;
                        }
                        if (event.key === 'Enter' && !event.shiftKey) {
                            event.preventDefault();
                            if (!event.repeat && this.mentionIndex >= 0) this.chooseMention(this.mentionResults[this.mentionIndex]);
                            return;
                        }
                    }
                    if (event.key === 'Enter' && !event.shiftKey) {
                        event.preventDefault();
                        if (!event.repeat && !this.selectingDocument && this.$refs.composer.value.trim() && !this.$refs.sendButton.disabled) this.$refs.composer.form.requestSubmit(this.$refs.sendButton);
                    }
                }
            }"
            x-on:study-advisor-scroll.window="closeMentions(); $nextTick(() => { $refs.chatLog.scrollTop = $refs.chatLog.scrollHeight; if (!compact) $refs.composer.focus(); })">
            @if ($turns === [])
                <div class="sd-chat__greeting">
                    <h2>What are we studying today?</h2>
                    <p class="sd-chat__hint">Ask about your syllabus, attendance, or exam plan.</p>
                </div>
            @endif

            <div x-ref="chatLog" x-init="$nextTick(() => $el.scrollTop = $el.scrollHeight)"
                class="sd-chat__log" role="log" aria-label="Study Advisor conversation">
                @if (count($turns) >= $this->historyLimit && $this->historyLimit < 100)
                    <x-filament::button type="button" color="gray" wire:click="loadEarlier">Show earlier messages</x-filament::button>
                @endif

                @foreach ($turns as $turn)
                    <div wire:key="advisor-turn-{{ $turn['id'] }}" class="sd-chat__turn">
                        <div class="sd-chat__bubble sd-chat__bubble--user">
                            <p class="sd-chat__byline">You · {{ $turn['sent_at'] }}</p>
                            @if ($turn['document_ids'] !== [])
                                <div class="sd-chat__documents" aria-label="Referenced documents">
                                    @foreach ($turn['document_ids'] as $documentId)
                                        @if ($documentNames->has($documentId))
                                            <span class="sd-chat__document" title="{{ $documentNames[$documentId] }}"><span class="sd-chat__document-name">{{ '@'.$documentNames[$documentId] }}</span></span>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                            <p class="sd-chat__message">{{ $turn['question'] }}</p>
                        </div>
                        <div class="sd-chat__bubble sd-chat__bubble--advisor">
                            <p class="sd-chat__byline">Study Advisor</p>
                            <div class="sd-chat__markdown">{!! \App\Actions\FormatStudyAdvisorReply::html($turn['answer']) !!}</div>
                        </div>
                    </div>
                @endforeach

                <div class="sd-chat__turn sd-chat__pending" wire:loading.block wire:target="sendQuestion">
                    <p class="sd-chat__byline">Study Advisor</p>
                    <span class="sd-chat__dots" role="status" aria-label="Study Advisor is thinking"><i></i><i></i><i></i></span>
                    <div class="sd-chat__markdown sd-chat__partial" wire:stream.replace="advisorAnswer"
                        x-init="$nextTick(() => { observer = new MutationObserver(() => { $refs.chatLog.scrollTop = $refs.chatLog.scrollHeight }); observer.observe($el, { childList: true, subtree: true, characterData: true }); })"></div>
                </div>
            </div>

            <form wire:submit="sendQuestion" class="sd-chat__form" x-on:submit.capture="if (selectingDocument) { $event.preventDefault(); $event.stopImmediatePropagation(); } else { closeMentions(); }">
                <div class="sd-chat__composer" x-on:click.outside="closeMentions()">
                    <div x-show="mentionOpen" x-cloak class="sd-chat__mention" x-ref="mentionList" id="sd-advisor-documents">
                        <p class="sd-chat__mention-heading">Your Library · Choose a document</p>
                        <div role="listbox" aria-label="Matching documents">
                            <template x-for="(item, index) in mentionResults" :key="item.id">
                                <button type="button" role="option" class="sd-chat__mention-option"
                                    :id="'sd-advisor-doc-' + item.id" :aria-selected="(index === mentionIndex).toString()"
                                    :disabled="!item.ready || selectingDocument" :title="item.name"
                                    x-on:mousedown.prevent x-on:click="chooseMention(item)">
                                    <span class="sd-chat__mention-kind" x-text="item.kind"></span>
                                    <span class="sd-chat__mention-label" x-text="item.name"></span>
                                    <span x-show="!item.ready" class="sd-chat__mention-status">No readable text</span>
                                </button>
                            </template>
                        </div>
                        <p x-show="mentionLoading" role="status" class="sd-chat__mention-heading">Searching documents…</p>
                        <p x-show="!mentionLoading && !mentionResults.length" class="sd-chat__mention-heading">No matching documents. Upload files in Library or try another name.</p>
                    </div>
                    @if ($this->documentIds !== [])
                        <div class="sd-chat__documents" aria-label="Selected documents">
                            @foreach ($this->documentIds as $documentId)
                                <span wire:key="advisor-document-{{ $documentId }}" class="sd-chat__document">
                                    <span class="sd-chat__document-name" title="{{ $documentNames[$documentId] ?? 'Document unavailable' }}">{{ '@'.($documentNames[$documentId] ?? 'Document unavailable') }}</span>
                                    <button type="button" class="sd-chat__document-remove" aria-label="Remove {{ $documentNames[$documentId] ?? 'document' }}" wire:click="removeDocument({{ $documentId }})" wire:loading.attr="disabled" wire:target="sendQuestion">&times;</button>
                                </span>
                            @endforeach
                        </div>
                    @endif
                    <textarea x-ref="composer" wire:model="question" rows="2" maxlength="2000"
                        placeholder="Ask anything about your studies. Type @ to select a document." class="sd-chat__input"
                        aria-label="Your message" aria-describedby="sd-chat-keyboard"
                        aria-autocomplete="list" aria-controls="sd-advisor-documents"
                        x-bind:aria-expanded="mentionOpen.toString()"
                        x-bind:aria-activedescendant="mentionOpen && mentionIndex >= 0 ? 'sd-advisor-doc-' + mentionResults[mentionIndex]?.id : null"
                        wire:loading.attr="disabled" wire:target="sendQuestion"
                        x-bind:readonly="selectingDocument"
                        x-on:input="if (!selectingDocument) updateMentions()" x-on:click="if (!selectingDocument) updateMentions()"
                        x-on:keydown="composerKey($event)"></textarea>
                    <div class="sd-chat__controls">
                        <p id="sd-chat-keyboard" class="sd-chat__hint">
                            <span wire:loading.remove wire:target="sendQuestion">{{ $activeSemester->name }}<span class="sd-chat__keys"> · Enter to send · Shift+Enter for a new line</span></span>
                            <span wire:loading wire:target="sendQuestion" role="status">Study Advisor is replying…</span>
                        </p>
                        <button x-ref="sendButton" type="submit" class="sd-chat__send" aria-label="Send message"
                            wire:loading.attr="disabled" wire:target="sendQuestion">
                            <svg aria-hidden="true" viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5m-5 5 5-5 5 5"/></svg>
                        </button>
                    </div>
                </div>
                @error('question') <p class="sd-chat__error" role="alert">{{ $message }}</p> @enderror
                <p class="sd-chat__footnote">Type @ to attach Library documents. Selected documents stay with this chat until removed. This chat history is separate from Telegram.</p>
            </form>
        </div>

                <aside id="sd-advisor-history" class="sd-chat-history" x-show="historyOpen" x-cloak
                    x-bind:role="compact ? 'dialog' : 'complementary'" x-bind:aria-modal="compact ? 'true' : null"
                    x-trap.inert.noscroll.noreturn="compact && historyOpen" aria-labelledby="sd-advisor-history-title">
                    <div class="sd-chat-history__heading">
                        <h2 id="sd-advisor-history-title">Chat history</h2>
                        <button type="button" class="sd-chat-history__close" x-ref="historyClose"
                            x-on:click="closeHistory()" aria-label="Close chat history"><span aria-hidden="true">&times;</span></button>
                    </div>
                    @forelse ($conversations as $conversation)
                        <button type="button" class="sd-chat-history__entry" wire:key="history-{{ $conversation['key'] }}"
                            wire:click="openChat('{{ $conversation['key'] }}')"
                            wire:loading.attr="disabled" wire:target="sendQuestion"
                            x-on:click="if (compact) closeHistory()"
                            @if ($conversation['key'] === $this->chatKey) aria-current="page" @endif
                            title="{{ $conversation['title'] }}">{{ $conversation['title'] }}</button>
                    @empty
                        <p class="sd-chat-history__empty">Your chats will appear here after you send a message.</p>
                    @endforelse
                    @if (count($conversations) >= $this->conversationLimit && $this->conversationLimit < 100)
                        <x-filament::button type="button" color="gray" wire:click="loadMoreConversations">Show more chats</x-filament::button>
                    @endif
                </aside>
            </div>
        </div>
    @endif
</x-filament-panels::page>
