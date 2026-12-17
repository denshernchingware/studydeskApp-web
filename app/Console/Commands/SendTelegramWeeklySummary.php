<?php

namespace App\Console\Commands;

use App\Actions\BuildStudyReport;
use App\Actions\PublishDueStudyReports;
use App\Models\StudyReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('telegram:send-weekly-summary {--week-start=} {--user=} {--dry-run}')]
#[Description('Preview a weekly Telegram report or publish weekly reports due now.')]
class SendTelegramWeeklySummary extends Command
{
    public function handle(BuildStudyReport $builder, PublishDueStudyReports $reports): int
    {
        $now = CarbonImmutable::now((string) config('app.timezone'));
        $weekStartOption = $this->option('week-start');
        $userOption = $this->option('user');

        if ($this->option('dry-run')) {
            $weekStartText = $weekStartOption ?? $now->startOfWeek(CarbonImmutable::MONDAY)->subWeek()->toDateString();
            $validator = Validator::make(
                ['week_start' => $weekStartText, 'user' => $userOption],
                ['week_start' => ['required', 'date_format:Y-m-d'], 'user' => ['nullable', 'integer', 'min:1']],
            );
            if ($validator->fails()) {
                $this->error('Use --week-start=YYYY-MM-DD and an optional numeric --user=<id>.');

                return self::FAILURE;
            }

            $start = CarbonImmutable::parse($weekStartText, $now->timezone)->startOfDay();
            if (! $start->isMonday() || $start->isAfter($now)) {
                $this->error('The week start must be a Monday no later than the current week.');

                return self::FAILURE;
            }

            $users = User::query()->whereNull('blocked_at')
                ->when(filled($userOption), fn ($query) => $query->whereKey((int) $userOption))
                ->orderBy('id')->cursor();
            foreach ($users as $user) {
                $end = $start->addDays(6)->min($now->startOfDay());
                $summary = $builder->build($user, $start, $end, $now);

                $this->line(sprintf('Weekly preview for user %d | %s to %s', $user->id, $start->toDateString(), $end->toDateString()));
                $this->line((string) ($summary['message'] ?? ''));
            }

            return self::SUCCESS;
        }

        if (filled($weekStartOption) || filled($userOption)) {
            $this->error('Use --week-start and --user only with --dry-run.');

            return self::FAILURE;
        }

        $result = $reports->publishDueAt($now, StudyReport::WEEKLY);
        $this->info(sprintf('Published %d weekly report(s); queued %d Telegram notification(s).', $result['published'], $result['queued']));

        return self::SUCCESS;
    }
}
