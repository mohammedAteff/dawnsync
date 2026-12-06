# Local verification · December 5, 2026

## Pre-release fixes (0.2.3)

Herd PHP 8.4.28 and PHPUnit 12.5.47 passed 36 tests and 305 assertions on each of in-memory SQLite and loopback MariaDB 10.11.18. The signed-out notification and fake Telegram delivery journey also passed with proc_open disabled (1 test, 35 assertions). Both public lockfiles are retained. The production assets were built with npm ci and npm run build.

| Rehearsal | Observed result |
|---|---|
| Enrollment and receipts | An old Accounts form and three-account preview created no replacement work after disconnect and fresh enrollment. Newly reviewed manual intents returned the owned job receipt. Worker claim rechecked enrollment and approval. Foreign owners could access neither account nor receipt. |
| Overlapping work | Independently minted identical plans reused the active plan. Daily and one-night rules shared one scheduled CLI execution, including an uncertain outcome. Distinct accounts at the same instant executed independently. |
| MariaDB cron | Two real restricted schedule:run processes produced one dashboard post, advanced the next date once, pruned an expired audit row and finished the latest tick. Two unrestricted workers with overlapping rules produced one fixture exec and two schedule histories. Successful rehearsals exited 0. Deliberate worker and invariant failures each exited 1 and cleaned their fixtures. |
| Upgrade | On representative SQLite and MariaDB data the notification approval and next instant survived. A legacy Codex plan became pending at a new version, its queued job became blocked, and both a completed brief and an uncertain result survived. Old approval snapshots retained their original version. |
| Telegram | The stale Personal chooser produced a fresh selector after reassignment to Study. Confirmations named the current account, required enabled controls and expired five minutes after delivery. Tests covered replay, deleted and superseded notices, valid pause/cancel delivery, the three-attempt 429 ceiling and both foreign-webhook guards. |
| Browser | Chromium 129, 375 and 1280 CSS pixels. With 80 consecutive W characters, Dashboard, Accounts, Scheduler and Activity measured exactly the viewport width. A 1,200-character brief also fit both widths. Add account wrapped with a 12 px gap on the phone and aligned on desktop. Filter aligned at both widths. Black dark/system-dark themes and keyboard skip-link focus passed. |
| Process boundary | A five-second fixture returned an immediate queued receipt. Killing the worker after the fixture recorded exec produced an uncertain receipt on recovery, with one invocation after another drain. A successful fixture returned its brief. The pinned CLI also retried a loopback HTTP 503 independently of DawnSync. See [the subscription notes](INTEGRATION_FEASIBILITY.md). |

Run the overlap rehearsal normally, with --codex, with --fail-worker and with --fail-invariant. The latter two should each exit 1. The upgrade rehearsal is php tests/integration/upgrade.php for a temporary SQLite database, or the same command with --mariadb for an empty local dawn_acceptance schema. It refuses a populated schema. Use the browser command below for the interactive flows.

## Hosted-only Telegram (0.2.2)

The current suite passed on in-memory SQLite and the dedicated MariaDB database (27 tests, 224 assertions on each). Synthetic Telegram responses verified webhook registration, chat linking and menu delivery. Tests also checked that localhost and Herd cannot activate Telegram or send credentials, and that an old polling configuration needs webhook registration to resume delivery. The local Windows task was removed. Scheduled warm-ups still use the normal application cron.

## Telegram setup from Settings (0.2.1)

The full application suite passed on in-memory SQLite and the dedicated MariaDB acceptance database (27 tests, 204 assertions each). Synthetic Telegram responses covered token verification, encrypted storage, operator access, protection of existing webhooks, hosted registration, private-chat confirmation, immediate menu delivery, local polling and update offsets. The migration reversed and reapplied on MariaDB. Two competing scheduler processes still produced one occurrence.

Chromium at 375 and 1280 pixels exercised the masked token field, error feedback and clearing of an invalid token after submission. The installed Windows receiver ran successfully with no bot configured. Live delivery awaits a token entered by the installation owner.

## Subscription warm-ups and UI audit

Verified with Herd PHP 8.4.28. The full suite passed on in-memory SQLite and dedicated MariaDB 10.11.18, 23 tests and 155 assertions on each. Two competing MariaDB scheduler processes produced one occurrence. Reversed and reapplied the warm-up migrations on the disposable MariaDB schema. npm ci and the production build passed.

Chromium at 375 and 1280 pixels checked the account and activity forms for aligned control bottoms on shared rows, horizontal overflow, estimate preview, theme persistence and an RGB 0,0,0 page background. Source review and regression tests covered historical run ownership after schedule reassignment/deletion, split-day ordering, dashboard delivery attribution, and confirmation expiry starting on Telegram delivery.

Synthetic tests covered three accounts at 04:00 for an 08:00 Cairo wake-up, duplicate approval, unsigned accounts, uncertain dispatch, a real subprocess returning a fixture morning brief, and private bot menus through simulated polling/webhooks. The installed native CLI reported an empty isolated profile unsigned. A live subscription response, real bot delivery and hosting limits require the installation owner’s account and host.

## Earlier notification-only release

| Check | Command | Observed result |
|---|---|---|
| Dependencies | composer validate --strict; npm ci; npm run build | Composer manifest valid. Vite produced local CSS, JS and manifest. |
| Application | php vendor/bin/phpunit | PHP 8.4.28, Laravel 13.45.0, PHPUnit 12.5.47; 16 tests, 110 assertions, zero failures and zero skips on in-memory SQLite. |
| Production database family | Same command with the dedicated MariaDB test environment | MariaDB 10.11.18 InnoDB; 16 tests, 110 assertions, zero failures and zero skips. |
| Competing cron | php tests/integration/overlap.php | Two independent artisan schedule:run processes competed for one due reminder. One job completed and the next date advanced once. |
| Schema lifecycle | php artisan migrate:reset --force; php artisan migrate --force | Both migrations reversed and reapplied on the dedicated local MariaDB database. |
| Host diagnostics | php artisan dawn:preflight | All local runtime/schema/engine checks passed with built assets and MariaDB. |
| Browser | python tests/browser_smoke.py | Headless Chromium at 375 px and 1280 px. Registered separate users; approved and posted a reminder; visited all five pages; no horizontal overflow or JS errors; saved dark theme persisted on reload. |
| Dependencies under audit | composer audit --locked; npm audit | Initial live Composer audit flagged four packages. Re-resolved for PHP 8.3 from Packagist and audited the updated lock. No known Composer advisories reported. |

## Reproduce

Use the README setup first. PHPUnit defaults to an in-memory DB, synthetic clock, blocked unexpected HTTP and a test-only app key. For MariaDB provision an **empty disposable database named dawn_acceptance** and a DB user scoped to that database. Export APP_ENV=testing, DB_CONNECTION=mysql, DB_DATABASE=dawn_acceptance, DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD. Run `php artisan migrate --force`, `php vendor/bin/phpunit` and `php tests/integration/overlap.php`. The suite refreshes this database. The overlap rehearsal refuses a populated users table. It creates and removes its own fixture and invokes the real Artisan cron entry twice.

The journey test uses Cairo 04:00/08:00, signs the user out before two ticks, verifies exactly one dashboard post, and confirms the destination and message ID using a fake Telegram reply. Other tests cover DST gaps/folds, selected/split days, previous-year reminders, edit invalidation, late ticks, manual duplicate intent, claim pause, a pause during delivery, recovery-code reuse, operator MFA, suspension, unauthorized ownership, pending deletion, private chat binding, webhook authentication, replay, expiry, retry instructions, ambiguous responses and interrupted sending leases. Provider outcome tests use synthetic adapter responses only.

Optional visual rehearsal requires Python with Playwright and installed Chromium. Use CHROMIUM_PATH and PHP_BINARY to select executables if needed. It creates its own temporary SQLite database and loopback server. A system Chrome launch initially failed on this machine; a local Chromium binary completed both viewports. The first mobile run also identified a theme control label issue, corrected before the final run.

## Release verification

### Clean checkout and release archive

Created a Git bundle of application commit `656ded2e41ec` and cloned it into a new directory. This avoided a Windows Git owner mismatch on the original working tree. The installation used normal public package metadata and cached public dependency archives. Neither reference checkout was required. Ran the README steps with PHP 8.3.37: Composer install, environment copy and key generation, fresh SQLite migration, npm ci, production asset build, full PHPUnit, schedule:run, config:cache and view:cache. All passed. The signed-out reminder and fake Telegram scenario also passed independently (one test, 35 assertions). Git status was clean afterward.

Built `DawnSync-656ded2e41ec.zip` with `python scripts/release.py` from the same commit. Size 7,525,158 bytes. SHA-256 `521ea0232eb5c9bf13708411d075268de4ee7ca48da19289239bddd05a4959d6`. Extracted the 6,000-entry archive to a separate directory. Production-mode configuration and view caching, route discovery (22 routes), Composer platform checks and sanitized preflight passed with PHP 8.3.37 against local MariaDB. No live bot or real provider was used.

A local backup rehearsal used a fresh synthetic MariaDB schema, a transaction-consistent dump, and a separate empty restore schema. With the same private key, the restored application decrypted the operator fixture and verified six recovery-code digests, one approved schedule, one completed job and its next UTC time.

The final dependency checks returned zero Composer and npm advisories. On this Windows machine 15 sequential warmed GET requests to the local sign-in page measured 128.5 ms median and 144.2 ms p95. These figures describe the local PHP development server. Host performance still needs measurement.

### Outstanding live checks

Real Hostinger cron, hosting resource limits, live private Telegram delivery and backup restoration require installation-specific checks. No live subscription operation was performed. [Readiness](PRODUCTION_READINESS.md)
