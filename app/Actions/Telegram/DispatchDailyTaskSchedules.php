<?php

namespace App\Actions\Telegram;

use App\Enums\TelegramDeliveryStatus;
use App\Jobs\SendTelegramDailyTaskSchedule;
use App\Models\TelegramAccount;
use App\Models\TelegramDelivery;
use Carbon\CarbonImmutable;

class DispatchDailyTaskSchedules
{
    public const NOTIFICATION_TYPE = 'daily_task_schedule';

    public const DEFAULT_SEND_AT = '08:00';

    public function __construct(private readonly BuildDailyTaskSchedule $builder) {}

    public function dispatchDueAt(CarbonImmutable $moment): int
    {
        $moment = $moment->setTimezone((string) config('app.timezone'));
        if (blank(config('services.telegram.bot_token'))) {
            return 0;
        }

        $queued = 0;
        $localDate = $moment->toDateString();
        TelegramAccount::query()
            ->whereNotNull('linked_at')
            ->whereNull('disabled_at')
            ->where('reminders_enabled', true)
            ->whereTime('daily_task_schedule_time', $moment->format('H:i').':00')
            ->whereHas('user', fn ($user) => $user->whereNull('blocked_at'))
            ->with('user')
            ->chunkById(100, function ($accounts) use ($moment, $localDate, &$queued): void {
                foreach ($accounts as $account) {
                    $user = $account->user;
                    if ($user === null || $user->isBlocked() || blank($account->chat_id)) {
                        continue;
                    }

                    $delivery = TelegramDelivery::query()->firstOrCreate(
                        ['dedupe_key' => "daily-task-schedule:{$user->id}:{$localDate}"],
                        fn (): array => [
                            'user_id' => $user->id,
                            'telegram_account_id' => $account->id,
                            'session_date' => $localDate,
                            'notification_type' => self::NOTIFICATION_TYPE,
                            'message_text' => $this->builder->build($user, $moment->startOfDay()),
                            'status' => TelegramDeliveryStatus::Pending,
                            'attempts' => 0,
                        ],
                    );

                    if ($delivery->status === TelegramDeliveryStatus::Pending
                        && (int) $delivery->telegram_account_id === (int) $account->id) {
                        SendTelegramDailyTaskSchedule::dispatch((int) $delivery->id);
                        $queued++;
                    }
                }
            });

        return $queued;
    }
}
