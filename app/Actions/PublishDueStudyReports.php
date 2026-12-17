<?php

namespace App\Actions;

use App\Enums\TelegramDeliveryStatus;
use App\Jobs\SendTelegramWeeklySummary;
use App\Models\StudyReport;
use App\Models\TelegramAccount;
use App\Models\TelegramDelivery;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class PublishDueStudyReports
{
    public function __construct(private readonly BuildStudyReport $builder) {}

    /**
     * A catch-up run makes the latest due periods available on the web, but
     * does not send out-of-hours Telegram messages after a missed run.
     *
     * @return array{published: int, queued: int}
     */
    public function publishDueAt(CarbonImmutable $now, ?string $onlyType = null, bool $catchUp = false): array
    {
        $now = $now->setTimezone((string) config('app.timezone'))->startOfMinute();
        $clock = $now->format('H:i').':00';
        $counts = ['published' => 0, 'queued' => 0];

        $users = User::query()->whereNull('blocked_at')->with('telegramAccount');

        if (! $catchUp) {
            $users->where(function ($query) use ($clock, $now): void {
                if ($clock === '18:00:00' && ($now->isSunday() || $now->day === 1)) {
                    $query->whereDoesntHave('telegramAccount', fn ($account) => $account->whereNull('disabled_at'));
                    $query->orWhereHas('telegramAccount', fn ($account) => $account->whereNull('disabled_at')->whereTime('weekly_summary_time', $clock));

                    return;
                }

                $query->whereHas('telegramAccount', function ($account) use ($clock, $now): void {
                    $account->whereNull('disabled_at')->whereTime('weekly_summary_time', $clock);

                    if ($now->day !== 1) {
                        $account->where('weekly_summary_day', $now->dayOfWeek);
                    }
                });
            });
        }

        $users->chunkById(100, function ($users) use ($now, $onlyType, $catchUp, &$counts): void {
            foreach ($users as $user) {
                $account = $user->telegramAccount?->disabled_at === null ? $user->telegramAccount : null;
                foreach ([StudyReport::WEEKLY, StudyReport::MONTHLY] as $type) {
                    if ($onlyType !== null && $type !== $onlyType) {
                        continue;
                    }

                    [$scheduled, $start, $end] = $this->latestPeriod($now, $account, $type);
                    if ((! $catchUp && ! $scheduled->eq($now)) || $user->created_at?->gt($end->endOfDay())) {
                        continue;
                    }

                    $report = StudyReport::query()->firstOrCreate(
                        ['user_id' => $user->id, 'type' => $type, 'period_start' => $start->toDateString()],
                        fn (): array => [
                            'period_end' => $end->toDateString(),
                            'published_at' => $now,
                            'payload' => $this->builder->build($user, $start, $end, $now),
                        ],
                    );
                    $counts['published'] += (int) $report->wasRecentlyCreated;

                    if (! $catchUp && $account !== null && $this->queueTelegram($report, $account)) {
                        $counts['queued']++;
                    }
                }
            }
        });

        return $counts;
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable, CarbonImmutable}
     */
    private function latestPeriod(CarbonImmutable $now, ?TelegramAccount $account, string $type): array
    {
        $time = (string) ($account?->weekly_summary_time ?? '18:00:00');

        if ($type === StudyReport::MONTHLY) {
            $scheduled = $now->startOfMonth()->setTimeFromTimeString($time);
            if ($scheduled->isAfter($now)) {
                $scheduled = $scheduled->subMonthNoOverflow();
            }
            $start = $scheduled->startOfMonth()->subMonthNoOverflow();

            return [$scheduled, $start, $start->endOfMonth()->startOfDay()];
        }

        $day = (int) ($account?->weekly_summary_day ?? CarbonImmutable::SUNDAY);
        $daysAgo = ($now->dayOfWeek - $day + 7) % 7;
        $scheduled = $now->subDays($daysAgo)->setTimeFromTimeString($time);
        if ($scheduled->isAfter($now)) {
            $scheduled = $scheduled->subWeek();
        }
        // Preserve the existing schedule: summarize only a completed Monday–Sunday week.
        $start = $scheduled->startOfWeek(CarbonImmutable::MONDAY)->subWeek();

        return [$scheduled, $start, $start->addDays(6)];
    }

    private function queueTelegram(StudyReport $report, TelegramAccount $account): bool
    {
        $weekly = $report->type === StudyReport::WEEKLY;
        if (($weekly ? ! $account->weekly_summary_enabled : ! $account->monthly_summary_enabled)
            || blank(config('services.telegram.bot_token')) || blank($account->chat_id)) {
            return false;
        }

        $start = $report->period_start->toDateString();
        if ($weekly && TelegramDelivery::query()->where('user_id', $report->user_id)
            ->where('dedupe_key', 'like', "weekly-summary:{$report->user_id}:%:{$start}")->exists()) {
            return false;
        }

        $message = sprintf(
            "%s study report\n%s to %s\n\n%s\n\nFull report: %s",
            $weekly ? 'Weekly' : 'Monthly',
            $report->period_start->format('j M Y'),
            $report->period_end->format('j M Y'),
            Str::limit((string) ($report->payload['message'] ?? $report->payload['summary'] ?? ''), 3000),
            route('filament.admin.resources.reports.view', ['record' => $report->id]),
        );

        $delivery = TelegramDelivery::query()->firstOrCreate(
            ['dedupe_key' => "study-report:{$report->id}:{$account->id}"],
            [
                'user_id' => $report->user_id,
                'telegram_account_id' => $account->id,
                'notification_type' => $weekly ? 'weekly_summary' : 'monthly_summary',
                'message_text' => $message,
                'status' => TelegramDeliveryStatus::Pending,
                'attempts' => 0,
            ],
        );

        if ($delivery->status !== TelegramDeliveryStatus::Pending) {
            return false;
        }

        SendTelegramWeeklySummary::dispatch((int) $delivery->id);

        return true;
    }
}
