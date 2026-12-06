# Security and privacy

The Laravel session guard hashes passwords, regenerates sessions on sign-in, validates CSRF on web forms, and requires reauthentication for recovery-code replacement, password changes and profile deletion. Authentication routes are throttled. The public form never assigns admin privileges. Password recovery consumes one of six random 128-bit codes by digest in the same transaction as the password update. Optional email has no recovery authority.

Operator access requires a password session and TOTP or a one-use MFA recovery code. An accepted TOTP counter cannot be reused. Privilege expires after 15 minutes. The session epoch invalidates prior logins after recovery, session revocation or suspension. The protected bootstrap command can create only the first operator.

Use HTTPS, secure HTTP-only session cookies, a private APP_KEY and disabled debug. Keep configuration, logs, DB backups, private documents and vendor outside the web root. Errors exposed by delivery workers use coarse status labels. Keep reverse proxy and outbound HTTP logging free of bot tokens and raw message bodies. [Laravel deployment](https://laravel.com/docs/13.x/deployment)

Codex credentials live in per-account private CLI directories. Restrict access and apply the same encryption and retention controls to any backups containing these directories. Final morning briefs appear to the account owner in Activity. [Host requirements](INTEGRATION_FEASIBILITY.md)

Delete a profile in Settings to remove its linked data. Deleting a manual account removes its schedules and history. Unlinking Telegram removes pending destinations and delivery records. A send already in flight can complete before revocation. An external message already delivered remains in the recipient’s chat. Reconcile uncertain sends manually. Use private encrypted backups with an explicit expiry. [Retention and restore](BACKUP_AND_RECOVERY.md)
