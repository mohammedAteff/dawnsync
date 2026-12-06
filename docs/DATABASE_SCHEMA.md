# Database schema

The migration in database/migrations is authoritative. Use UTC for persisted instants and the stored IANA timezone for the schedule or user-facing display.

| Tables | Ownership and purpose |
|---|---|
| users, recovery_codes | Unique username, hashed password, preferences, admin flag, encrypted TOTP, session epoch and one-use recovery digests. Codes cascade with the user. |
| accounts, usage_snapshots | Manual account label and plan. Snapshots carry optional percentages, source and observation time. Indexed by account/time. |
| schedules, approvals | Composite account/user foreign key enforces ownership. Indexed status/next time. Immutable approved version and rule per schedule/version. |
| jobs | Unique occurrence or manual intent, version, times, attempts and sanitized outcome. Indexed schedule/time and status/time. |
| telegram_bindings, telegram_updates, confirmations | One confirmed private destination per user, unique sender/chat, update-ID deduplication, expiring hashed controls bound to schedule versions. |
| outbox, delivery_attempts | Event key deduplicates intent. The parent tracks current status, attempt count, availability or lease expiry and terminal time. Each attempt records its number, start, finish and sanitized outcome. Indexed by status/availability. |
| service_state, audit | Singleton controls, latest tick start, in-progress token, completed heartbeat, retention and limits. Admin changes carry actor, subject and time. |

Profile/account/schedule deletion cascades dependent personal records. Unlink removes binding-dependent messages and confirmations. Job history is separate from delivery status. Simple session and cache files stay private in storage. The database holds opaque Codex profile IDs, final morning briefs and submission receipts. The CLI stores sign-in credentials in a separate private directory. Warm-up jobs retain the account at dispatch. Existing jobs are backfilled using the account attached to the schedule at migration time.

Codex plans, approvals and jobs bind to the reviewed enrollment. The jobs table enforces a unique enrollment and UTC dispatch target for scheduled claims. Manual intents have a null dispatch target. A colliding schedule keeps a skipped history row pointing to the executing job. A completed brief, worker claim, local CLI start and Telegram receipt are separate observations. On upgrade, review and edit legacy Codex plans. Previously queued subscription jobs become blocked. The migration retains prior approvals and completed or uncertain outcomes.
