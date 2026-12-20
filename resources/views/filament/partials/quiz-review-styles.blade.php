<style>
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
