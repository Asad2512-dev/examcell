# Examination automation

Automation is available to active administrators at `/admin/automation`. Existing examination records are preserved. The migration was applied locally after restoring the stopped MAMP MySQL 8 server; no credentials were changed and no application tables were reset.

## Using the Automation Center

1. Select the academic session and examination. For an existing examination, open Rules and choose **Add examination rules**. New examinations completed through the wizard receive these rules automatically.
2. Review readiness on Overview. Every requirement uses actual records, with links to resolve missing configuration. Admit cards are included only when enabled for the examination.
3. In Rules, configure each rule's mode and settings. Semi-Automatic is the default. Manual rules run only on request; Automatic rules run when eligible. Disabled rules cannot run, and disabling a queued rule cancels its execution when the worker rechecks it.
4. Run Now requests a task. In Semi-Automatic mode, approve or reject it on Overview with a reason. This authorizes the task, not an academic approval.
5. Review and approve the generated date sheet in Examinations. Seating and invigilation then become eligible. Review the arrangements and publish through the existing examination workflow. Published schedules remain immutable and changes use the existing revision workflow.
6. Enable admit cards on the examination. The published examination becomes eligible for queued card generation. Existing valid private PDFs and QR references are reused; each student gets a deduplicated availability notice.
7. Manage marks deadlines through Marks. Overview offers per-paper deadline locking and time-limited reopening with a required recorded reason. Teacher overrides take precedence over the course deadline. Submitted marks and approved/published results retain their existing locks and correction workflows.
8. Once marks are submitted and complete, draft results can be calculated. Follow the existing submission, review and approval transitions. Open statistical anomaly flags must be reviewed before approval/publication. GPA/CGPA continue using the existing institutional grading and attempt policy.
9. For an approved batch, save a future publication time on Overview. Enable the scheduled publication rule and approve its task if using Semi-Automatic mode. Clearing the time cancels scheduled publication eligibility. The worker checks approval and due time again before publishing.
10. History provides filters, pagination, safe error details, retry for failed runs and cancellation of pending work. Cancelled work keeps any already-completed cards; cancellation does not reverse academic records. Completed lifecycle tasks cannot be run twice for the same examination; daily tasks have one run per local calendar day.

Overview links to academic review and existing reserve replacement proposals. Duty replacement continues to require administrator approval, validates department reserves, time conflicts and workload, and notifies both teachers. The automation uses these existing services rather than replacing their policies.

## Architecture and data

`AutomationEngine` owns requests, approval decisions, idempotency and execution transactions. `LifecycleActions` calls existing SchedulingService, SeatingService, DutyService, ResultsService and ReportService. `Readiness` derives applicable requirements. `AutomationNotices` persists unique delivery keys and uses WorkflowNotice and existing notification preferences.

The after-commit `ExaminationChanged` event queues discovery after wizard completion, examination approval/publication, submitted marks and result approval. The scheduler is a recovery path and scans active examinations every five minutes. Existing daily backups and password-reset pruning remain scheduled. Rules are scoped to an examination and runs persist its academic-session ID; workers reject changed contexts. HTTP reads and actions enforce the selected academic context and active administrator middleware. Horizon authorization is explicit even in local environments.

The additive migration creates:

- `automation_rules`: unique examination/rule, enabled flag, mode, JSON settings.
- `automation_runs`: unique SHA-256 idempotency key, examination/session/actor foreign keys, status and time indexes, snapshotted configuration, safe error/details, batch reference.
- `automation_run_steps`: unique run/step status and JSON details.
- `automation_approvals`: one decision per run, administrator, reason and decision time.
- `automation_deliveries`: unique examination/user/event delivery ledger.
- Native `job_batches` storage.
- `exam_courses.lock_marks_after_deadline` (off by default) and `marks_reopened_until`.
- `result_batches.publish_at` (nullable).

No existing table is replaced. Rollback removes automation history and added settings; do not roll back an installation with history you must retain without a backup. Foreign keys restrict deleting referenced examinations, sessions and rules. Existing academic records are not deleted.

Queue jobs revalidate state, use database row locks and transactions, dispatch after commits, retry with backoff, and use a cache overlap lock. The default automation attempts are three with 60/300/900-second backoff, a 300-second task timeout and 900-second queue reservation. Workers should have a 360-second timeout. Admit cards are one 120-second job per student in a Laravel batch, followed by a job chain to finalize and rediscover. Failure does not publish or approve anything. Stale queued requests can be rediscovered after 15 minutes; failed runs require explicit retry. If a batch still has pending work, cancel or finish that batch before retrying.

AI is optional and advisory. Existing assistant, conflict recommendations, announcement drafts, reserve suggestions, anomaly analysis and performance services remain available. The summary rule can optionally queue an AI explanation of aggregate counts through the existing AiClient. With no real provider key, it records a deterministic fallback explanation. Provider failures do not invalidate the core summary. It never receives individual marks or writes academic decisions.

Email is disabled by default. In-app notices use existing notification settings, with new Automation and Reminders preference groups. Optional workflow email uses existing verified RecoveryMail/SMTP configuration and a separate after-commit queued notification, so SMTP retries do not roll back academic work. SMTP does not guarantee exactly-once delivery across network failures; the database ledger prevents repeated application notice requests.

## Local macOS / MAMP

Use the installed MAMP PHP binary (here `/Applications/MAMP/bin/php/php8.4.1/bin/php`) and MySQL 8. If the socket is missing, start MySQL from MAMP. This environment's server is port 8889 and socket `/Applications/MAMP/tmp/mysql/mysql.sock`. Keep your existing username and password. Do not copy placeholder credentials over `.env`.

```sh
composer install
php artisan examcell:db-check
php artisan migrate
npm ci
npm run build
php artisan serve
```

In two additional terminals, for the default development queue:

```sh
php artisan queue:work database --sleep=3 --tries=3 --timeout=360
php artisan schedule:work
```

Redis is optional for development. To use it, install/start a local Redis server, set `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, and the `REDIS_*` variables from `.env.example`. Predis is installed, so the PHP Redis extension is not required. Redis databases 0 and 1 are defaults; use distinct prefixes/databases for separate installations.

```sh
php artisan config:clear
php artisan horizon
php artisan horizon:status
```

Do not run Horizon for database queues. Its worker environments are disabled unless the environment queue is Redis; its HTTP dashboard also checks the active queue driver and administrator role. Horizon manages the Redis workers, so an additional `queue:work redis` is unnecessary.

Other environment settings: `AUTOMATION_ENABLED=true`, `AUTOMATION_TRIES=3`, `AUTOMATION_EMAIL=false`, `DB_QUEUE_RETRY_AFTER=900`. Do not use `sync` for production orchestration. For shared production workers use Redis cache locks. Application/university timezone determines calendar dates and publication inputs.

## Linux production

Configure PHP 8.2+ with the project's required extensions, MySQL, Redis, a web server serving `public/`, private writable storage, a shared application key, and verified SMTP if email is desired. Install Composer dependencies without dev packages and build assets. Back up first, run `php artisan migrate --force`, and cache configuration/views. Keep Redis on a private network with authentication appropriate to your deployment.

Install the example [cron entry](../deploy/automation-cron.example) and [Supervisor configuration](../deploy/automation-supervisor.conf), adjusting paths and user. Select **one** queue program: Horizon for Redis, or the commented database worker alternative.

```sh
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start examcell-horizon
php artisan schedule:list
php artisan horizon:status
```

At deployment, `php artisan horizon:terminate` lets Supervisor restart workers on the new code. For database workers use `php artisan queue:restart`. Scheduler execution must run every minute. `withoutOverlapping` protects scheduled discovery/backups; database idempotency and row locks protect concurrent execution. Monitor `queue:failed`, Automation History, scheduler/worker logs and Supervisor status. Do not expose raw failed-job payloads or worker logs to students or teachers. Keep private backups outside the web root.

## Verification and limitations

Tests must use a dedicated MySQL database ending in `_test`. The test harness refuses the application database. Browser fixtures use a separate `examcell_browser_test`; do not run fixture commands with the application database.

```sh
php vendor/bin/phpunit
npm run test:frontend
npm run build
DB_DATABASE=examcell_browser_test php artisan migrate
DB_DATABASE=examcell_browser_test php tests/browser/fixture.php
DB_DATABASE=examcell_browser_test npm run test:automation
DB_DATABASE=examcell_browser_test php tests/automation-smoke.php
DB_DATABASE=examcell_browser_test php artisan queue:work database --stop-when-empty --timeout=360
DB_DATABASE=examcell_browser_test php tests/automation-smoke.php verify
```

Install Playwright's Chromium (`npx playwright install chromium`) or provide `CHROMIUM_EXECUTABLE_PATH` for an installed Chrome. Reuse existing browser fixtures only in a fresh isolated database; they intentionally create fixed test identities and are not idempotent.

The Automation browser test checks admin tabs, keyboard modal dismissal, mobile overview, teacher/student workflows, role restrictions and JavaScript errors. The real-worker smoke check verifies database queues, card batching, chaining and final status. A Redis/Horizon smoke run should use an isolated `REDIS_PREFIX` and the same dedicated test database; stop its Horizon process afterward. Do not start an application queue worker merely to test a deployment: it may execute real pending operations.

Email delivery and live AI-provider connectivity require external configuration and are not inferred from placeholder/demo fallback configuration. A successful `AiClient::configured()` may mean demo fallback is enabled; use AiSettings::keyConfigured() to distinguish a real key. Linux cron/Supervisor examples require installation on the target server; this macOS session cannot verify that deployment.

## Session verification (11 December 2026)

- MAMP MySQL 8.0.40 connected successfully after starting the stopped server. Existing migrations were already applied; the additive automation migration is now applied as batch 6. Tests use `examcell_test`; browser/worker checks use `examcell_browser_test`.
- Final isolated full backend suite after dependency updates and all changes: **177 tests / 2,818 assertions passed**. This includes 19 automation tests and explicit Horizon authorization coverage.
- All six frontend tests passed. Production Vite build passed without unresolved font warnings; fonts are emitted as versioned build assets. Blade compilation, preflight and whitespace checks passed.
- Actual database worker processed the admit-card orchestration, two card jobs, batch callbacks and the finalization/discovery chain. The automation completed and both cards were present.
- Redis returned PONG. A temporary Horizon process with an isolated Redis prefix processed the summary automation successfully. It was stopped afterward; the default application queue remains database-backed. No application worker was started to consume real tasks.
- Scheduler execution at a controlled five-minute boundary ran `examcell:automation` successfully against the isolated database. Schedule listing preserves existing backups and reset pruning.
- Browser automation passed administrator tabs, settings-dialog keyboard dismissal, mobile overview, teacher/student workflow access, Automation access restrictions and absence of JavaScript errors. Chrome was used through `CHROMIUM_EXECUTABLE_PATH` because the Playwright-managed Chromium executable was absent.
- The legacy `npm run test:browser` suite now passes all 24 checks, including the corrected date-sheet selection, current disclosure/confirmation controls and mobile navigation. Browser fixtures use an isolated database, storage directory and port 8013.
- A real AI key is present, but the live structured-response connectivity check with fallback disabled failed. No key or raw provider response was printed. Review provider credentials/access using the existing AI settings. Core scheduling, grading, results and automation do not require this service.
- SMTP is not configured/verified (current transport: log); no real email delivery is claimed. Enable optional email only after configuring/testing the existing email settings.
- Composer audit after compatible updates reports no known security vulnerability advisories. This is the current audit result, not a guarantee against unknown vulnerabilities.
- Linux Cron/Supervisor installation has not been performed from macOS. Example files are provided for deployment review.

## Dependencies

Added Laravel Horizon and Predis (with Horizon's Laravel Sentinel dependency). Compatible updates within the existing constraints removed the reported Composer advisories. Official references: [Laravel 12 queues](https://laravel.com/docs/12.x/queues) and [Horizon](https://laravel.com/docs/12.x/horizon).

Installed key versions:

- `laravel/framework` v12.77.0
- `laravel/horizon` v5.52.0
- `laravel/sentinel` v1.1.0
- `predis/predis` v3.8.0

The test harness also serializes PHPUnit processes sharing the same `_test` database using a filesystem lock. This prevents one process resetting the isolated schema while another is testing. Application data is never used by these tests.

## Created and modified files

- `.gitignore` — modified to exclude database-test lock files
- `.env.example` — modified
- `README.md` — modified
- `app/Events/ExaminationChanged.php` — created
- `app/Http/Controllers/AutomationController.php` — created
- `app/Jobs/DiscoverExaminationAutomation.php` — created
- `app/Jobs/ExecuteAutomation.php` — created
- `app/Jobs/FinishAutomationAdmits.php` — created
- `app/Jobs/GenerateAutomationAdmit.php` — created
- `app/Jobs/GenerateAutomationAdvice.php` — created
- `app/Listeners/QueueExaminationAutomation.php` — created
- `app/Models/AutomationRule.php` — created
- `app/Models/AutomationRun.php` — created
- `app/Models/ExamCourse.php` — modified
- `app/Models/MarkSubmission.php` — modified
- `app/Models/ResultBatch.php` — modified
- `app/Notifications/WorkflowEmail.php` — created
- `app/Notifications/WorkflowNotice.php` — modified
- `app/Providers/AppServiceProvider.php` — modified
- `app/Services/AcademicContext.php` — modified
- `app/Services/AuditService.php` — modified
- `app/Services/Automation/AutomationEngine.php` — created
- `app/Services/Automation/AutomationNotices.php` — created
- `app/Services/Automation/LifecycleActions.php` — created
- `app/Services/Automation/Readiness.php` — created
- `app/Services/GradingService.php` — modified
- `app/Services/MarksService.php` — modified
- `app/Services/ResultsService.php` — modified
- `app/Services/SeatingService.php` — modified
- `app/Services/Settings.php` — modified
- `app/View/WorkspaceNavigation.php` — modified
- `composer.json` — modified
- `composer.lock` — modified
- `config/automation.php` — created
- `config/cache.php` — modified
- `config/database.php` — modified
- `config/horizon.php` — created
- `config/queue.php` — modified
- `database/migrations/2026_12_11_000001_create_examination_automation.php` — created
- `deploy/automation-cron.example` — created
- `deploy/automation-supervisor.conf` — created
- `docs/Examination-Automation.md` — created
- `package.json` — modified
- `public/build/assets/Inter-Bold-DJlYPwri.ttf` — created
- `public/build/assets/Inter-Bold-DufW_dsu.woff` — created
- `public/build/assets/Inter-Medium-CzMtop8L.woff` — created
- `public/build/assets/Inter-Medium-DvphOyYU.ttf` — created
- `public/build/assets/Inter-Regular-BMa5IoM-.ttf` — created
- `public/build/assets/Inter-Regular-Cqh48ztc.woff` — created
- `public/build/assets/Inter-SemiBold-BEUPqj-s.ttf` — created
- `public/build/assets/Inter-SemiBold-lh35E3PT.woff` — created
- `public/build/assets/app-BDYxuu87.css` — created
- `public/build/assets/app-CSSw4PLQ.css` — removed generated asset
- `public/build/manifest.json` — modified
- `resources/css/design-system/typography.css` — modified
- `resources/views/admin/automation.blade.php` — created
- `resources/views/backend/rooms.blade.php` — modified
- `resources/views/components/assets.blade.php` — modified
- `resources/views/public/admit-verification.blade.php` — modified
- `routes/console.php` — modified
- `routes/web.php` — modified
- `tests/Feature/ExaminationAutomationTest.php` — created
- `tests/Feature/PresentationTest.php` — modified
- `tests/Feature/WorkspaceNavigationTest.php` — modified
- `tests/TestCase.php` — modified
- `tests/automation-smoke.php` — created
- `tests/browser/automation.cjs` — created
