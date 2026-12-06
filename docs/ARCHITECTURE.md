# Architecture and execution

One Laravel process handles each HTTP request or cron invocation. Blade renders the five pages. All bundled CSS and JavaScript are served locally. The authenticated user and session epoch gate workspace access. Each account belongs to one user. The bot and website call the same version-aware Planner.

## Schedule lifecycle

Saving writes a pending-approval version and clears approval. Preview uses the exact UTC occurrence and the civil rule. Approval must match the server’s recomputed occurrence and version. The application snapshots each approved rule. Pause retains approval. Resume requires the current approved version and recomputes a future occurrence. Cancellation clears the next occurrence. One-time rules finish after execution. A manual reminder uses a separate UUID intent and leaves the next recurring occurrence in place.

Calendar selects wake dates in the rule’s IANA timezone, moving the reminder to the preceding date when its clock time exceeds wake time. It tries possible UTC offsets, skips nonexistent civil times and chooses the first occurrence of repeated times. Selected days refer to the wake date. Split rules use alternate times on the complement of the selected days.

## Cron and recovery

The database holds the next due instant. Each tick examines up to 64 active schedules and attempts at most eight per user. A transaction locks service state, schedule, user and account, rechecks approval and pause flags, records the unique occurrence, creates the optional outbox intent and advances recurrence. A crash before commit rolls back the transaction. A rerun after commit sees the advanced occurrence. For this local operation the started and completed timestamps can be identical.

The grace period is the larger of 15 minutes and the configured cron interval. A late tick records one missed representative occurrence and advances directly to the next future date. It never floods users with a series of missed reminders. The scheduled callback performs tick, outbox, warm-up and pruning work in-process. A unique token ties the latest start to its completion. A failed tick retains its unfinished marker. Completed ticks persist during a claims pause. A gap longer than the larger of three minutes and three intervals is recorded on recovery.

Telegram fetches a bounded batch separately. Sending leases expire after 45 seconds. A confirmed success requires a message ID and matching destination. Ambiguous external results require review. See [Telegram security](TELEGRAM_SECURITY.md). Shared-host latency and resource ceilings remain installation-specific.
