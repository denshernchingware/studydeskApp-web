<?php

namespace App\Ai\Agents;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;
use Stringable;

class WebStudyAdvisor implements Agent, HasTools
{
    use Promptable;

    public function __construct(private readonly StudyAdvisor $advisor) {}

    public function instructions(): Stringable|string
    {
        return $this->advisor->instructions()."\nYou are replying in the signed-in StudyDesk admin chat. For the web chat you may use Markdown for bold, short headings and lists; the plain-text formatting restriction above applies only to Telegram. The web and Telegram conversations have separate histories.";
    }

    public function tools(): iterable
    {
        return $this->advisor->tools();
    }
}
