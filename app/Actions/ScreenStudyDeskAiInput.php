<?php

namespace App\Actions;

use App\Models\AiSecurityEvent;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ScreenStudyDeskAiInput
{
    private const ENDPOINT = 'https://api.groq.com/openai/v1/chat/completions';

    private const MAX_BYTES = 32768;

    private const CHUNK_BYTES = 1050;

    private const OVERLAP_BYTES = 160;

    private const FLAGGED = 'StudyDesk flagged this input as a possible prompt injection. Remove instructions aimed at the AI and try again.';

    private const UNAVAILABLE = 'The AI security check could not finish. Nothing was sent to the main AI model. Try again shortly.';

    /** Return a user-safe reason if the main model must not receive the input. */
    public function rejection(string $feature, int $userId, string ...$inputs): ?string
    {
        return $this->screen($feature, $userId, true, ...$inputs);
    }

    public function requireAllowedWithoutExcerpt(string $field, string $feature, int $userId, string ...$inputs): void
    {
        $message = $this->screen($feature, $userId, false, ...$inputs);
        if ($message !== null) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    private function screen(string $feature, int $userId, bool $includeAuditExcerpt, string ...$inputs): ?string
    {
        $input = trim(implode("\n\n", $inputs));
        if ($input === '') {
            return null;
        }
        if (! mb_check_encoding($input, 'UTF-8') || strlen($input) > self::MAX_BYTES) {
            $this->audit($feature, $userId, 'unavailable');

            return 'This input is too long or unreadable for the AI security check. Try a shorter UTF-8 section.';
        }

        if (app(LocalPromptInjectionRules::class)->matches($input)) {
            $this->audit($feature, $userId, 'flagged', flaggedInput: $includeAuditExcerpt ? $input : null);

            return self::FLAGGED;
        }

        try {
            $apiKey = (string) config('ai.providers.groq.key');
            $model = (string) config('studydesk.prompt_guard.model', 'meta-llama/llama-prompt-guard-2-86m');
            $threshold = (float) config('studydesk.prompt_guard.threshold', .7);
            $hashKey = (string) config('app.key');
            if ($apiKey === '' || $hashKey === '' || $model === '' || $threshold <= 0 || $threshold >= 1) {
                throw new RuntimeException('Prompt screening credentials or configuration unavailable.');
            }

            foreach ($this->chunks($input) as $chunk) {
                $hash = hash_hmac('sha256', $userId.'|'.$feature.'|'.$model.'|'.$threshold.'|'.$chunk, $hashKey);
                $cacheKey = 'studydesk-prompt-screen:'.$hash;
                if (Cache::get($cacheKey) === true) {
                    continue;
                }

                $response = Http::withToken($apiKey)->acceptJson()->connectTimeout(3)->timeout(8)
                    ->post(self::ENDPOINT, ['model' => $model, 'messages' => [['role' => 'user', 'content' => $chunk]]]);
                $value = $response->json('choices.0.message.content');
                if (! $response->successful() || ! is_string($value) || ! is_numeric(trim($value))) {
                    throw new RuntimeException('Prompt screening provider response unavailable.');
                }
                $score = (float) $value;
                if (! is_finite($score) || $score < 0 || $score > 1) {
                    throw new RuntimeException('Prompt screening provider score invalid.');
                }
                if ($score >= $threshold) {
                    $this->audit($feature, $userId, 'flagged', $score, $includeAuditExcerpt ? $chunk : null);

                    return self::FLAGGED;
                }
                Cache::put($cacheKey, true, now()->addHour());
            }
        } catch (Throwable) {
            $this->audit($feature, $userId, 'unavailable');

            return self::UNAVAILABLE;
        }

        return null;
    }

    public function requireAllowed(string $field, string $feature, int $userId, string ...$inputs): void
    {
        $message = $this->rejection($feature, $userId, ...$inputs);
        if ($message !== null) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /** Include saved, user-editable text that the advisor's tools can return. */
    public function advisorStudyData(User $user, Semester $semester): string
    {
        abort_unless((int) $semester->user_id === (int) $user->id, 403);
        $subjects = $user->subjects()->where('semester_id', $semester->id)
            ->with('syllabusUnits.topics')->orderBy('id')->get();
        $lines = [$semester->name];
        foreach ($subjects as $subject) {
            array_push($lines, $subject->name, $subject->code, $subject->exam_study_focus);
            foreach ($subject->syllabusUnits as $unit) {
                $lines[] = $unit->title;
                foreach ($unit->topics as $topic) {
                    $lines[] = $topic->title;
                }
            }
        }
        foreach ($user->timetableSlots()->whereIn('subject_id', $subjects->modelKeys())->orderBy('id')->pluck('label') as $label) {
            $lines[] = $label;
        }

        return implode("\n", array_filter($lines, fn ($value) => is_string($value) && $value !== ''));
    }

    /** @return iterable<string> */
    private function chunks(string $text): iterable
    {
        $offset = 0;
        $length = strlen($text);
        while ($offset < $length) {
            $chunk = mb_strcut($text, $offset, self::CHUNK_BYTES, 'UTF-8');
            yield $chunk;
            $end = $offset + strlen($chunk);
            if ($end >= $length) {
                break;
            }
            $offset = $end - self::OVERLAP_BYTES;
            while ((ord($text[$offset]) & 0xC0) === 0x80) {
                $offset++;
            }
        }
    }

    private function audit(string $feature, int $userId, string $outcome, ?float $score = null, ?string $flaggedInput = null): void
    {
        try {
            AiSecurityEvent::query()->create([
                'user_id' => $userId,
                'feature' => $feature,
                'outcome' => $outcome,
                'score' => $score,
                'excerpt' => $outcome === 'flagged' && $flaggedInput !== null
                    ? app(MakeAiAuditExcerpt::class)->forFlag($flaggedInput)
                    : null,
            ]);
        } catch (Throwable) {
            // Never fall through to the main model when an audit write fails.
            Log::warning('StudyDesk AI security event could not be written.', [
                'feature' => $feature, 'outcome' => $outcome,
            ]);
        }
    }
}
