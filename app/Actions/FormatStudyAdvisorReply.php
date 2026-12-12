<?php

namespace App\Actions;

use Illuminate\Support\Str;

class FormatStudyAdvisorReply
{
    public static function html(string $reply, bool $streaming = false): string
    {
        if ($streaming && substr_count($reply, '**') % 2 !== 0) {
            $last = strrpos($reply, '**');
            $reply = substr_replace($reply, '', $last, 2);
        }

        $html = Str::markdown($reply, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        // Replies are text, not a surface for loading external images.
        return preg_replace('/<img\b[^>]*>/i', '', $html) ?? '';
    }
}
