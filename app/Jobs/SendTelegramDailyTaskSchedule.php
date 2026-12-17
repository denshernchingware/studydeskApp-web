<?php

namespace App\Jobs;

use App\Actions\Telegram\DispatchDailyTaskSchedules;
use App\Enums\TelegramDeliveryStatus;
use App\Models\TelegramDelivery;
use App\Services\Telegram\TelegramBotClient;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SendTelegramDailyTaskSchedule implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 900;

    public int $tries = 1;

    public function __construct(public readonly int $telegramDeliveryId) {}

    public function uniqueId(): string
    {
        return (string) $this->telegramDeliveryId;
    }

    public function handle(TelegramBotClient $telegramBotClient): void
    {
        $delivery = TelegramDelivery::query()
            ->where('notification_type', DispatchDailyTaskSchedules::NOTIFICATION_TYPE)
            ->with(['telegramAccount', 'user'])
            ->find($this->telegramDeliveryId);

        if ($delivery === null || $delivery->status !== TelegramDeliveryStatus::Pending) {
            return;
        }

        $account = $delivery->telegramAccount;
        $user = $delivery->user;
        if ($account === null || $user === null || $user->isBlocked()
            || $account->linked_at === null || $account->disabled_at !== null || ! $account->reminders_enabled
            || blank($account->chat_id) || blank($delivery->message_text)
            || (int) $account->user_id !== (int) $delivery->user_id
            || $delivery->session_date?->toDateString() !== now(config('app.timezone'))->toDateString()) {
            TelegramDelivery::query()->whereKey($delivery->id)
                ->where('status', TelegramDeliveryStatus::Pending->value)
                ->update([
                    'status' => TelegramDeliveryStatus::Failed->value,
                    'last_error' => 'The account or daily task schedule is no longer eligible for delivery.',
                ]);

            return;
        }

        // Claim atomically even if the same row reaches two queue workers.
        $claimed = TelegramDelivery::query()->whereKey($delivery->id)
            ->where('status', TelegramDeliveryStatus::Pending->value)
            ->update([
                'status' => TelegramDeliveryStatus::Sending->value,
                'attempts' => $delivery->attempts + 1,
            ]);
        if ($claimed !== 1) {
            return;
        }

        $response = $telegramBotClient->sendMessage($account->chat_id, $delivery->message_text);
        $telegramMessageId = data_get($response, 'result.message_id');

        if (! is_int($telegramMessageId) && ! is_string($telegramMessageId)) {
            throw new RuntimeException('Telegram did not return a message ID.');
        }

        $delivery->update([
            'status' => TelegramDeliveryStatus::Sent,
            'telegram_message_id' => (string) $telegramMessageId,
            'sent_at' => now(config('app.timezone')),
            'last_error' => null,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Telegram daily task schedule delivery failed.', [
            'delivery_id' => $this->telegramDeliveryId,
            'exception_type' => $exception === null ? null : $exception::class,
        ]);

        TelegramDelivery::query()->whereKey($this->telegramDeliveryId)
            ->where('notification_type', DispatchDailyTaskSchedules::NOTIFICATION_TYPE)
            ->where('status', '!=', TelegramDeliveryStatus::Sent->value)
            ->update([
                'status' => TelegramDeliveryStatus::Failed->value,
                'last_error' => 'Telegram could not deliver the daily task schedule.',
            ]);
    }
}
