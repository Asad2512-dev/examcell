# Local FYP demonstration

Open http://localhost:8000/sign-in. These fictional accounts are local demonstration identities only:

| Role | Login | Local password |
|---|---|---|
| Administrator | admin@gmail.com | 12345678 |
| Teacher | teacher@gmail.com | 12345678 |
| Student | student@gmail.com | 12345678 |

Existing identities, login addresses and password hashes are retained. The administrator automatically enters the dedicated FYP academic context after login. Other administrators retain their existing context behavior.

`php artisan examcell:demo-setup` is the single additive, resumable setup command. It checks connectivity, applies pending migrations, seeds dedicated records, configures all seven rules, drives actual service transitions, consumes only the `examcell-demo` database queue, verifies results and private files, and starts local detached services. It never runs `migrate:fresh`, wipes tables, processes the general application queue or invokes the old login-transfer seeder. `FypDemoSeeder` delegates to the same command.

The dataset includes 300 students, 30 teachers, two administrators, three departments/program labels, six sections, 12 courses, 1,200 enrollments, six accessible 60-seat halls and teacher availability. Program names use the existing section structure; no parallel degree-program subsystem was introduced. Five examinations include:

- **Upcoming Finals:** published conflict-checked date sheet, seating, primary/reserve duties, 300 private QR cards and notifications.
- **Ongoing Midterms:** completed and upcoming papers, published seating/duties and 300 cards.
- **Marks Collection Midterms:** submitted, partially entered and untouched papers, actual missing marks and overdue reminders; results calculation deliberately fails validation.
- **Completed Finals:** 1,200 calculated course results, independently reviewed statistical outliers, approved result batch and actual scheduled publication; recheck and correction requests remain available for review.
- **Retry Safety Exercise:** a genuine no-papers validation failure, exhausted native queue retries, then addition of a valid demonstration paper and successful retry of the same run. History includes the failed step and real attempt counts.

The principal four sittings contain 96 papers and 4,800 actual seat assignments. The safety exercise adds one paper/date sheet. There are 3,840 component marks, 1,200 published results and 600 PDFs. Setup uses a persisted anchor date, so rerunning it does not duplicate records or reissue QR references. Daily scheduler activity and user interactions appropriately add new activity records. Separate planning clocks inside the setup command simulate the original planning sessions for historical demonstrations; all normal time-sensitive service validation remains active. The running website and workers always use the real clock.

All workflows use SchedulingService, SeatingService, DutyService, MarksService, ResultsService and AutomationEngine. Marks are saved/submitted by assigned demonstration teachers. Academic approvals use the independent demo reviewer. Anomaly reviews record reasons and audit entries. Scheduled publication stores a publication time, waits until due in the controlled simulation and calls the normal approved-to-published transition. No successful history rows are inserted by the seeder.

Demo date-sheet automation is restricted to the six reserved halls. Demo jobs are routed to a dedicated queue; no general worker is started. Demo automation and duty-request administrator notices reach only dedicated demo administrators. Fictional addresses never receive workflow email. Live AI is disabled specifically for dedicated demo identities; authorized records/offline responses have explicit source badges and are never labelled as successful live AI responses. Existing non-demo AI configuration is retained.

The local `.env` uses the verified Redis queue connection and the `examcell_fyp_horizon:` Horizon metadata prefix. Credentials were not changed. A dedicated database worker also runs for development queue verification. Native PHP pcntl/posix double-fork launching keeps local services alive after setup exits. PIDs are stored privately at `storage/app/private/fyp-demo/runtime.json`; logs are under `storage/logs/fyp-demo-*.log`. Repeating setup checks those PIDs and avoids starting duplicate managed services. The web server listens on 127.0.0.1:8000. This is local demonstration startup, not a replacement for production Supervisor/Cron.

Verification includes the full backend suite in `examcell_test`, frontend tests, production build, real database jobs/batches/chains, a genuine Redis summary processed by Horizon, scheduler operation, the three-role FYP browser suite, and independent decoding of the QR image extracted from an actual student PDF. The PDF was also rendered and visually inspected. The broad legacy browser check uses its own MySQL database, private storage and port 8013; its older selectors were updated to open a specific date sheet, expand request forms, confirm sensitive actions and target the mobile overlay unambiguously.

Optional SMTP and live-provider connectivity remain unavailable. The demo uses working in-app notifications and explicitly labelled offline responses; no successful external delivery/connectivity is claimed. Expected failed automation history is part of the safety demonstration.

Final verification on 11 December 2026: **182 backend tests / 2,829 assertions**, **six frontend tests**, **24 legacy browser checks**, the dedicated three-role FYP browser checks, signed QR verification and production build all passed. The QR image embedded in an actual PDF independently decoded to its exact signed URL. The native scheduler executed automation discovery and Horizon snapshots at 11:05 and 11:10. Both demo queues were drained; the history contained 30 completed runs, one intentional missing-marks failure and two pending approvals. The retry exercise completed after four actual attempts. All 35 predefined rule records are enabled.

The three presentation logins were reassigned on request. Earlier demonstration identities were retained under `previous-login-{id}@demo.examcell.test` without changing their passwords or academic records. Identity mappings preserve FYP isolation, offline AI behavior and the email suppression guard after the address change.
