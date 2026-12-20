<x-filament-panels::page>
    @include('filament.partials.quiz-review-styles')

    <x-filament::section heading="Frequently asked questions" description="Find out how to use StudyDesk.">
        <div class="sd-quiz-review">
            @forelse ($faqs as $faq)
                <article class="sd-quiz-review__card" aria-labelledby="faq-{{ $faq->id }}" wire:key="faq-{{ $faq->id }}">
                    <header class="sd-quiz-review__head">
                        <div class="sd-quiz-review__meta">
                            <p class="sd-quiz-review__number">Question {{ $loop->iteration }}</p>
                            @if ($canManageFaqs)
                                <div class="sd-quiz-review__meta">
                                    <x-filament::button type="button" size="sm" color="gray"
                                        wire:click="mountAction('editFaq', { faqId: {{ $faq->id }} })"
                                        aria-label="Edit FAQ {{ $loop->iteration }}" wire:loading.attr="disabled">
                                        Edit
                                    </x-filament::button>
                                    <x-filament::button type="button" size="sm" color="danger"
                                        wire:click="mountAction('deleteFaq', { faqId: {{ $faq->id }} })"
                                        aria-label="Delete FAQ {{ $loop->iteration }}" wire:loading.attr="disabled">
                                        Delete
                                    </x-filament::button>
                                </div>
                            @endif
                        </div>
                        <h3 id="faq-{{ $faq->id }}" class="sd-quiz-review__prompt">{{ $faq->question }}</h3>
                    </header>
                    <div class="sd-quiz-review__body">
                        <section class="sd-quiz-review__answer sd-quiz-review__answer--reference">
                            <h4 class="sd-quiz-review__label">Answer</h4>
                            <p class="sd-quiz-review__copy">{{ $faq->answer }}</p>
                        </section>
                    </div>
                </article>
            @empty
                <p>No FAQs yet.</p>
            @endforelse
        </div>
    </x-filament::section>
</x-filament-panels::page>
