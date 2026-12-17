<?php

namespace App\Console\Commands;

use App\Actions\PublishDueStudyReports;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('study:publish-reports {--catch-up : Publish missed web reports without Telegram sends}')]
#[Description('Publish scheduled weekly and monthly study reports, and queue opted-in Telegram delivery.')]
class PublishStudyReports extends Command
{
    public function handle(PublishDueStudyReports $reports): int
    {
        $result = $reports->publishDueAt(
            CarbonImmutable::now((string) config('app.timezone')),
            catchUp: (bool) $this->option('catch-up'),
        );
        $this->info(sprintf('Published %d report(s); queued %d Telegram notification(s).', $result['published'], $result['queued']));

        return self::SUCCESS;
    }
}
