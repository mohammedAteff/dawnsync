# Release readiness

The local candidate supports notification-only and subscription warm-ups. The user journey, MariaDB locking, delivery outcomes and responsive screens have local evidence. Deployment approval belongs to the installation owner. [Test report](TEST_REPORT.md)

The release archive from application commit `656ded2e41ec` passed local production-mode boot and preflight. A clean checkout passed on PHP 8.3.37. An isolated MariaDB dump and restore preserved the encrypted operator fixture and approved job state. The archive checksum is recorded in the test report.

| Gate | Status | Owner action |
|---|---|---|
| Hosting plan and cron | Pending on actual host | Verify PHP CLI/web, private/public layout, DB capacity, permissions, TLS, resource ceilings, cadence, two advancing completions and one actual due post. |
| Real Telegram delivery | Pending | Configure the installation bot, approve webhook registration, confirm a private chat, then observe a real reminder. |
| Data recovery | Pending on host | Perform an isolated encrypted-backup restore and verify owner access, scheduler state and safe resumption. |
| Subscription warm-ups | Fixture-tested locally, live host check pending | Verify native Codex and PHP process support, enroll the intended ChatGPT account and confirm one manual and one unattended brief in their owned Activity receipts. |
| Distribution | Owner decision pending | Select the project license and repository visibility before publication. Do not publish private configuration. |
| CI on GitHub | Workflow provided | Run after the owner chooses to publish or connects a remote. |

No installation-specific credentials are required to run the fixture-backed acceptance suite. [Hostinger deployment](DEPLOYMENT_HOSTINGER.md) · [Bot setup](TELEGRAM_SETUP.md)
