# StudyDesk

StudyDesk is a study planner built with Laravel and Filament. It connects your timetable, attendance, syllabus progress, and exam dates so you can see what you’ve covered and what to study next.

## A look inside

### Attendance dashboard

See what’s scheduled today and how many classes are present, absent, or unmarked. In this screenshot, 1 present mark out of 14 expected sessions gives 7.1% attendance.

![StudyDesk dashboard with attendance totals, today's schedule, and a consistency chart](docs/images/attendance-dashboard.png)

### Syllabus-based quizzes

Pick a subject with a saved syllabus, choose the difficulty and up to 25 questions, and optionally focus on topics you missed. Open a past quiz to review your score and answers.

![Quiz setup with subject, question count, level, missed-topic practice, and recent attempts](docs/images/syllabus-quizzes.png)

### Study Advisor

Ask about your syllabus, attendance, or exam plan. Start a new chat or reopen a conversation from History. Web chat history is separate from Telegram.

![Study Advisor chat with a message box and a collapsible conversation history](docs/images/study-advisor.png)

## What you can do

- **Plan the semester.** Add subjects and choose one repeating timetable or separate timetables for each week.
- **Track attendance.** Mark classes present or absent. Attendance is based on present marks divided by timetable sessions that have started; unmarked sessions are shown separately.
- **Track syllabus progress.** Break each subject into units and topics, tick off what you’ve completed, and see progress by subject and unit. AI-assisted text imports can be previewed before saving.
- **Prepare for exams.** Add exam dates and estimates for remaining study time. The planner works toward finishing the syllabus two weeks before the exam so there’s time for revision.
- **Practise and review.** Generate syllabus-based quizzes, see your score, and revisit missed topics. Ask Study Advisor about your study plan in the web app. Telegram reminders and summaries are optional.

## Install locally

**Requirements:** Git, PHP 8.4 or newer with PDO SQLite and the extensions required by Composer, Composer 2, and Node.js 22.12+ with npm. PHP 8.4 is required for the included development test suite.

### 1. Clone and configure

```bash
git clone https://github.com/denshernchingware/studydeskApp-web.git
cd studydeskApp-web
composer install
npm ci
```

Copy `.env.example` to `.env`:

- macOS/Linux: `cp .env.example .env`
- Windows PowerShell: `Copy-Item .env.example .env`

In `.env`, keep `DB_CONNECTION=sqlite` and set `STUDYDESK_ADMIN_EMAILS=admin@example.test` (or substitute your own local admin email throughout). Create an empty SQLite database:

- macOS/Linux: `touch database/database.sqlite`
- Windows PowerShell: `New-Item database/database.sqlite -ItemType File`

### 2. Set up the database and first account

```bash
php artisan key:generate
php artisan migrate
php artisan make:filament-user
php artisan studydesk:init-admin admin@example.test
```

At the user creation prompt, enter the same email you put in `STUDYDESK_ADMIN_EMAILS`, then choose a password. The final command gives that existing account Super Admin access on this fresh install. Add other local users from **Accounts** in the admin panel.

### 3. Build and run

```bash
npm run build
php artisan serve
```

Open [http://localhost:8000/admin/login](http://localhost:8000/admin/login) and sign in. Start by creating a semester, adding a subject, and setting up a timetable.

**Optional integrations:** Leave provider keys blank for local work on the core app. To try AI chat, quiz generation, or AI syllabus import, configure your own `GROQ_API_KEY`. See [Telegram setup](TELEGRAM/) for the optional bot. Never commit `.env`, credentials, or real database files.

## Tests and contributions

```bash
composer test
```

To propose a change, fork the repo, create a branch in your fork, and open a pull request into `main`. Describe what changed and how you tested it. Use dummy data if you attach screenshots.
