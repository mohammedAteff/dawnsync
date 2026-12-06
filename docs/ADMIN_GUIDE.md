# Operator guide

Create the first operator from a private terminal with `php artisan dawn:owner USERNAME`. Choose a new username, save separate password and MFA recovery codes, and enroll the printed secret in an authenticator. Public registration creates regular users. Open Administration and verify MFA. Operator verification lasts 15 minutes.

Review aggregate users, manual accounts, schedules, runs, latest tick start and completion, last recovery, Telegram configuration and recent delivery or run errors. Configuration alone provides no evidence that a message arrived. Search users by username prefix, change schedule limits, suspend/reactivate or revoke session epochs. Suspension pauses active schedules and removes the Telegram binding. Reactivation requires users to deliberately resume eligible schedules and link again.

Set registration, default limits and retention (7–365 days). Pause new claims before maintenance. An already completed dashboard operation retains its true outcome. Pending/uncertain external sends need review. Operator changes appear in the audit list. The scheduler prunes bounded batches approximately hourly. New ticks still update the heartbeat with claims paused.

An overdue heartbeat needs an hPanel check of the cron output, credentials, path and resource ceilings. Total host/DB outages and backup failures need monitoring outside the application. Re-enable after recovery and verify one near-future occurrence. [Hosting preflight](HOSTING_PREFLIGHT.md)
