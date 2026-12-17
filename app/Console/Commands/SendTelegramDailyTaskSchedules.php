<?php

namespace App\Console\Commands;

use App\Actions\Telegram\BuildDailyTaskSchedule;
use App\Actions\Telegram\DispatchDailyTaskSchedules;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('telegram:send-daily-task-schedules {--dry-run : Print a preview without saving or sending} {--user= : Owner ID for preview only} {--date= : Local date, YYYY-MM-DD, for preview only}')]
#[Description('Queue Telegram task schedules due at the selected local time.')]
class SendTelegramDailyTaskSchedules extends Command
{
    public function handle(BuildDailyTaskSchedule $builder, DispatchDailyTaskSchedules $dispatcher): int
    {
        $now = CarbonImmutable::now((string) config('app.timezone'));
        $owner = $this->option('user');
        $date = $this->option('date');

        if ($this->option('dry-run')) {
            $validator = Validator::make(
                ['user' => $owner, 'date' => $date],
                ['user' => ['required', 'integer', 'min:1'], 'date' => ['nullable', 'date_format:Y-m-d']],
            );
            if ($validator->fails()) {
                $this->error('Pass --dry-run --user=<id> with an optional --date=YYYY-MM-DD.');

                return self::FAILURE;
            }

            $user = User::query()->whereNull('blocked_at')->find((int) $owner);
            if ($user === null) {
                $this->error('No eligible owner matches that ID.');

                return self::FAILURE;
            }

            $day = $date === null ? $now->startOfDay() : CarbonImmutable::parse($date, $now->timezone)->startOfDay();
            $this->line($builder->build($user, $day));

            return self::SUCCESS;
        }

        if ($owner !== null || $date !== null) {
            $this->error('Use --user and --date only with --dry-run.');

            return self::FAILURE;
        }

        $this->info(sprintf('Queued %d daily task schedule(s).', $dispatcher->dispatchDueAt($now)));

        return self::SUCCESS;
    }
}
