<?php

namespace App\Console\Commands;

use App\Actions\Telegram\DispatchDueYoutubeReminders;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class SendYoutubeReminders extends Command
{
    protected $signature = 'youtube:remind';

    protected $description = 'Send due StudyDesk YouTube study block reminders to their owners on Telegram';

    public function handle(DispatchDueYoutubeReminders $reminders): int
    {
        if (blank(config('services.telegram.bot_token'))) {
            return self::SUCCESS;
        }

        $results = $reminders->handle(CarbonImmutable::now(config('app.timezone')));
        $this->info(sprintf('YouTube reminders: %d sent, %d failed.', $results['sent'], $results['failed']));

        return $results['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
