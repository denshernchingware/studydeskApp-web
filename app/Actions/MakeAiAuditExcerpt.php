<?php

namespace App\Actions;

use Illuminate\Support\Str;
use Normalizer;

final class MakeAiAuditExcerpt
{
    public function forFlag(string $input): ?string
    {
        $text = Normalizer::normalize($input, Normalizer::FORM_KC) ?: $input;
        $text = preg_replace('/[\p{Cf}\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
        if (! is_string($text) || trim($text) === '') {
            return null;
        }

        // If the submission appears to contain a credential, do not keep a snippet at all.
        foreach (['app.key', 'ai.providers.groq.key', 'services.telegram.bot_token', 'services.telegram.webhook_secret',
            'database.connections.mysql.password', 'database.connections.mariadb.password',
            'database.connections.pgsql.password', 'database.connections.sqlsrv.password',
            'database.connections.mysql.url', 'database.connections.mariadb.url', 'database.connections.pgsql.url',
            'database.connections.sqlsrv.url'] as $key) {
            $secret = config($key);
            if (is_string($secret) && $secret !== '' && str_contains($text, $secret)) {
                return null;
            }
        }

        $patterns = [
            '/-----\s*begin[^\r\n]{0,45}private key\s*-----/iu',
            '/\b(?:gsk_|sk-(?:proj-)?|gh[pousr]_|github_pat_|xox[baprs]-|AKIA|ASIA)[a-z0-9_-]{8,}/i',
            '/\b[a-z0-9_-]{10,}\.[a-z0-9_-]{10,}\.[a-z0-9_-]{10,}\b/i',
            '/\b\d{6,12}:[a-z0-9_-]{24,}\b/i',
            '/\bbearer\s+\S{8,}/iu',
            '/\b(?:password|passwd|passphrase|secret|credential|[a-z0-9_]*(?:api|access|signing|private|app)[ _-]*key|[a-z0-9_]*token)[s]?\b["\x27]?\s*(?:=|:|\bis\b)\s*\S+/iu',
            '~\b[a-z][a-z0-9+.-]*://[^\s/@:]+:[^\s/@]+@~iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text) !== 0) {
                return null;
            }
        }

        // Store only the relevant line for local flags, rather than the surrounding document.
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            if (app(LocalPromptInjectionRules::class)->matches($line)) {
                $text = $line;
                break;
            }
        }
        $text = preg_replace('/[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}.\-]+\.[\p{L}]{2,}/u', '[redacted email]', $text);
        $text = preg_replace('/(?<!\w)\+?\d[\d() .\-]{7,}\d(?!\w)/u', '[redacted number]', $text ?? '');

        return filled($text) ? Str::limit(trim($text), 500) : null;
    }
}
