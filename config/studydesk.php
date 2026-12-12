<?php

$adminEmails = array_map(
    static fn (string $email): string => strtolower(trim($email)),
    explode(',', (string) env('STUDYDESK_ADMIN_EMAILS', '')),
);

return [
    'admin_emails' => array_values(array_filter($adminEmails)),
    'prompt_guard' => [
        'model' => env('STUDYDESK_PROMPT_GUARD_MODEL', 'meta-llama/llama-prompt-guard-2-86m'),
        'threshold' => env('STUDYDESK_PROMPT_GUARD_THRESHOLD', 0.7),
    ],
];
