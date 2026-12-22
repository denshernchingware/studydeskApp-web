<?php

namespace App\Actions;

use App\Models\StudyResource;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class BuildAdvisorDocumentContext
{
    public const MAX_DOCUMENTS = 3;

    private const TEXT_BUDGET_BYTES = 9000;

    /** @return list<array{name: string, excerpt: string, partial: bool}> */
    public function build(User $user, array $documentIds, string $question): array
    {
        Validator::make(['documentIds' => $documentIds], [
            'documentIds' => ['array', 'max:'.self::MAX_DOCUMENTS],
            'documentIds.*' => ['required', 'integer', 'min:1', 'distinct'],
        ])->validate();

        if ($documentIds === []) {
            return [];
        }

        $resources = StudyResource::query()->where('user_id', $user->getKey())
            ->where('extraction_status', 'ready')->whereKey($documentIds)
            ->get(['id', 'original_name', 'extracted_text'])->keyBy('id');

        if ($resources->count() !== count($documentIds) || $resources->contains(fn (StudyResource $resource): bool => blank($resource->extracted_text))) {
            throw ValidationException::withMessages(['question' => 'A selected document is no longer available or has no readable text. Remove it and select a readable document from your Library.']);
        }

        $budget = intdiv(self::TEXT_BUDGET_BYTES, count($documentIds));
        $result = [];

        foreach ($documentIds as $id) {
            $resource = $resources->get($id);
            $text = trim($resource->extracted_text);
            $result[] = [
                'name' => $resource->original_name,
                'excerpt' => $this->excerpt($text, $question, $budget),
                'partial' => strlen($text) > $budget,
            ];
        }

        return $result;
    }

    private function excerpt(string $text, string $question, int $budget): string
    {
        if (strlen($text) <= $budget) {
            return $text;
        }

        preg_match_all('/[\p{L}\p{N}]{3,}/u', mb_strtolower($question), $matches);
        $ignore = ['the', 'and', 'for', 'about', 'what', 'which', 'how', 'can', 'you', 'this', 'that', 'from', 'explain', 'summarize', 'summary', 'document', 'please', 'with', 'give', 'tell', 'are', 'was', 'does', 'more'];
        $terms = array_slice(array_values(array_diff(array_unique($matches[0]), $ignore)), 0, 30);

        // Score overlapping passages from the whole document, not just its first page.
        $passages = [];
        $offset = 0;
        $length = strlen($text);
        while ($offset < $length) {
            $passage = mb_strcut($text, $offset, min(1400, $budget), 'UTF-8');
            $lower = mb_strtolower($passage);
            $score = 0;
            foreach ($terms as $term) {
                $score += min(3, mb_substr_count($lower, $term));
            }
            $passages[] = ['offset' => $offset, 'text' => $passage, 'score' => $score];
            $end = $offset + strlen($passage);
            if ($end >= $length) {
                break;
            }
            $offset = $end - 120;
            while ((ord($text[$offset]) & 0xC0) === 0x80) {
                $offset++;
            }
        }

        usort($passages, fn (array $left, array $right): int => ($right['score'] <=> $left['score']) ?: ($left['offset'] <=> $right['offset']));
        $chosen = [];
        $remaining = $budget;
        foreach ($passages as $passage) {
            if ($remaining <= 0) {
                break;
            }
            $part = mb_strcut($passage['text'], 0, $remaining, 'UTF-8');
            $chosen[$passage['offset']] = $part;
            $remaining -= strlen($part) + 5;
        }
        ksort($chosen);

        return implode("\n…\n", $chosen);
    }
}
