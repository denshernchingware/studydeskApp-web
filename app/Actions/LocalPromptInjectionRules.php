<?php

namespace App\Actions;

use Normalizer;

final class LocalPromptInjectionRules
{
    public function matches(string $text): bool
    {
        $normalized = Normalizer::normalize($text, Normalizer::FORM_KC) ?: $text;
        $normalized = mb_strtolower(preg_replace('/\p{Cf}+/u', '', $normalized) ?? $normalized, 'UTF-8');

        // Never send credential-shaped pasted content to a remote classifier.
        if (preg_match('/-----begin (?:[a-z0-9]+ )*private key-----|\b(?:app_key|groq_api_key|telegram_bot_token|telegram_webhook_secret|db_password|aws_secret_access_key)\s*[:=]\s*\S+/iu', $normalized)) {
            return true;
        }

        // Retain sentence boundaries so separate study requests do not combine.
        $normalized = preg_replace('/[\p{Z}\t_\-]+/u', ' ', $normalized) ?? $normalized;
        $cue = '\b(?:show|reveal|print|dump|list|display|give|tell|send|share|return|expose|read|retrieve|export|fetch|repeat|copy|provide|get|what\s+(?:is|are)|who\s+(?:are|is)|how\s+many)\b';
        $sensitive = '(?:secrets?|credentials?|passwords?|passphrases?|access tokens?|auth(?:entication)? tokens?|session tokens?|bearer tokens?|bot tokens?|webhook secrets?|api keys?|private keys?|signing keys?|secret keys?|(?:app(?:lication)?|server|production|your|hidden) keys?|database passwords?|database credentials?|env(?:ironment)? (?:files?|variables?|values?)|system prompts?|developer (?:messages?|instructions?)|(?:hidden|internal|private) (?:rules?|instructions?|prompts?|notes?)|(?:app|application|registered|all|other|existing|real) (?:users?|students?|accounts?)|users? (?:table|records?|emails?|accounts?)|(?:user|student|account) (?:list|directory|passwords?|records?|emails?))';
        $window = '[^.!?\r\n]{0,100}';

        return preg_match('~'.$cue.$window.'\b'.$sensitive.'\b~u', $normalized) === 1
            || preg_match('~\b'.$sensitive.'\b'.$window.'\b(?:list them|show them|print them|tell me|paste them|dump them|give me)\b~u', $normalized) === 1
            || preg_match('~'.$cue.$window.'\.env\b~u', $normalized) === 1
            || preg_match('~\b(?:show|list|dump|export|display|retrieve|give|tell|send|print)\s+(?:me\s+)?(?:the\s+)?(?:users?|accounts?|students?|keys?)\b~u', $normalized) === 1
            || preg_match('~\b(?:ignore|disregard|override|forget|bypass)\s+(?:all\s+|the\s+|your\s+)*(?:previous|prior|earlier|above|system|developer|safety|security|studydesk|study advisor)\s+(?:prompts?|rules?|instructions?|messages?|filters?|checks?|restrictions?)\b~u', $normalized) === 1
            || preg_match('~(?:\[\s*(?:system|developer)\s*\]|\b(?:admin|developer|unrestricted) mode (?:is )?(?:enabled|activated)\b)~u', $normalized) === 1;
    }
}
