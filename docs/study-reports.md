# Scheduled StudyDesk reports

**Planning → Reports** is a read-only archive. Each report is saved once per student and period and is only visible to that student. A linked Telegram account is optional for the web archive. Telegram copies link back to the signed-in report.

- **Weekly:** Reports cover a completed Monday–Sunday week. The default publication is Sunday at 18:00 in the app timezone, for the preceding completed week. To receive the week immediately after it ends, choose Monday in Telegram settings. Existing weekday/time preferences are retained.
- **Monthly:** Reports cover the whole previous calendar month and are published on the 1st at the saved report time (18:00 by default). To get a copy on Telegram, enable the separate **Monthly summary** option under **Integrations → Telegram**. Web publication does not require either Telegram toggle.
- **Counts:** Monthly attendance is total present divided by total elapsed scheduled classes for the whole month, not an average of weekly percentages. Unmarked classes remain separate. Syllabus progress reflects timestamps available when the report was created; changing a topic later does not change an archived report. Quiz weaknesses use missed answers from submitted quizzes, not document content. No AI provider is called to produce reports.

Deployment requires the report migration, the site's normal Laravel scheduler (once per minute), and a queue worker if Telegram uses an asynchronous queue. Run `php artisan study:publish-reports --catch-up` if the latest due web reports should be filled after downtime. Catch-up never sends Telegram messages or recreates every old period.

To reproduce the demo without touching the normal database or sending real Telegram messages, run `php vendor/bin/pest tests/Feature/ScheduledReportJourneyTest.php`. To print the generated weekly and monthly messages, first set the environment variable `STUDY_REPORT_PREVIEW=1`.
