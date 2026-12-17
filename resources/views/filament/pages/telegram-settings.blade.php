<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <x-slot name="heading">Private Telegram connection</x-slot>
            <x-slot name="description">
                Connect your private Telegram account to receive StudyDesk reminders and interact with the study assistant.
            </x-slot>

            @if ($this->account)
                <div class="space-y-2 text-sm">
                    <p class="font-medium text-success-700 dark:text-success-400">Telegram is connected.</p>
                    <p class="text-gray-600 dark:text-gray-300">
                        Linked {{ $this->account->linked_at->timezone(config('app.timezone'))->format('M j, Y H:i') }}
                        ({{ config('app.timezone') }}).
                    </p>
                    <p class="text-gray-600 dark:text-gray-300">
                        Study reminders are {{ $this->account->reminders_enabled ? 'enabled' : 'paused' }}. This controls subject and YouTube reminders and the daily task schedule.
                    </p>
                    <p class="text-gray-600 dark:text-gray-300">
                        Daily task schedule: {{ substr($this->account->daily_task_schedule_time, 0, 5) }} ({{ config('app.timezone') }}).
                    </p>
                    <p class="text-gray-600 dark:text-gray-300">
                        Weekly Telegram reports are {{ $this->account->weekly_summary_enabled ? 'enabled' : 'paused' }} for
                        {{ \App\Models\TimetableSlot::WEEKDAYS[$this->account->weekly_summary_day] ?? 'Sunday' }}
                        at {{ substr($this->account->weekly_summary_time, 0, 5) }} ({{ config('app.timezone') }}).
                    </p>
                    <p class="text-gray-600 dark:text-gray-300">
                        Monthly Telegram reports are {{ $this->account->monthly_summary_enabled ? 'enabled' : 'paused' }} for the first day of each month at the same time.
                    </p>
                    <p class="text-gray-600 dark:text-gray-300">Weekly and monthly reports remain available in StudyDesk even if Telegram delivery is paused.</p>
                </div>
            @else
                <div class="space-y-3 text-sm text-gray-600 dark:text-gray-300">
                    <p>Generate a one-time link, then open it in Telegram's private chat with your StudyDesk bot.</p>
                    @if ($linkUrl)
                        <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                            <a href="{{ $linkUrl }}" target="_blank" rel="noopener noreferrer" class="font-medium text-primary-600 underline dark:text-primary-400">
                                Open Telegram to connect
                            </a>
                            <p class="mt-2 break-all text-xs">This link expires in 10 minutes and can be used once.</p>
                        </div>
                    @endif
                    @if (blank(config('services.telegram.bot_token')) || blank(config('services.telegram.bot_username')) || blank(config('services.telegram.webhook_secret')))
                        <p class="text-warning-700 dark:text-warning-400">
                            Telegram is not configured yet. Set the bot token, bot username, and webhook secret in the environment, then reload configuration.
                        </p>
                    @endif
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
