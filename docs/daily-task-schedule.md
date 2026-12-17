# Daily Telegram task schedule

StudyDesk queues **Schedule for today** at the time the user chooses under **Integrations → Telegram → Daily task time**. The default is **8:00 a.m. in `APP_TIMEZONE`** (`Asia/Kolkata` for the local app). It includes unfinished tasks due today and overdue unfinished tasks, not completed or future tasks. A quiet day still gets a short message. It has no action buttons.

The message goes only to the account owner’s active linked Telegram chat when **Study reminders** are enabled in **Integrations → Telegram**. This same setting already controls subject and YouTube reminders. Weekly and monthly report settings are independent.

The existing Laravel scheduler must run every minute, and a queue worker must run if the app uses an asynchronous queue. Run the additive database migration when releasing. If the host misses the configured scheduling minute, the app does not send a late catch-up message automatically. Changing the time after today’s message is sent does not send it again.

Preview one user’s schedule without publishing or contacting Telegram:

```sh
php artisan telegram:send-daily-task-schedules --dry-run --user=1 --date=2026-12-18
```
