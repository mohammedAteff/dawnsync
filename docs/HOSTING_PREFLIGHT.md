# Installation preflight

1. In hPanel verify domain HTTPS, PHP version/extensions, minimum cron interval and database/CPU/memory limits. Obtain the absolute CLI PHP and private application paths. Compare the web PHP configuration in hPanel to the CLI configuration.
2. Run `php -v`, `php -m`, `composer check-platform-reqs --no-dev` if Composer is installed, then `php artisan dawn:preflight` in the configured private application directory. It reports runtime checks, recent completion and optional native Codex capability. On first boot the completed-tick check awaits cron.
3. Open `/up` for a sanitized web boot check. Visit the sign-in page and verify built assets and HTTPS cookies. Use the deployed cron PHP binary, release path and identity to run `php artisan schedule:run`. Approve one near-future notification and sign out. Pass when two completion timestamps advance, Activity shows exactly one due dashboard post and the next recurrence advances once. Check the host cron log and Dashboard’s latest start if completion stalls.
4. Confirm the maximum time and memory for one tick in staging under realistic due-job and Telegram load. Test a verified private chat after installing the webhook. Record exact plan, timestamps, cadence and pass/fail in the installation’s private runbook.

Public cron documentation shows where to find output and common causes of missed ticks. [Cron troubleshooting](https://www.hostinger.com/support/1583514-troubleshooting-cron-jobs-at-hostinger/)
