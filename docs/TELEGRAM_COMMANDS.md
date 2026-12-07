# Telegram command and event map

Personal bots offer /help, /accounts, /status, /usage, /next, /last, /jobs, /errors and /health. Use /accounts to choose an account. Enable /warmup, /pause and /resume individually under Commands and allow controls on the account. Confirm each action in the verified private chat.

## Legacy shared bot

The command catalog in app/Domains/Notifications/Bot.php controls eligible commands and help text. Use a private bot chat. The webhook records incoming updates and queues replies. A reply can take one or more host ticks.

| Command | Permission and output |
|---|---|
| /start CODE | Associate an unused, unexpired website request with this sender. Complete confirmation on the site. |
| /start, /help | Show the linked user’s eligible commands. |
| /status, /next | Show next approved warm-up. Status also shows the latest run. |
| /accounts | Up to twelve owned account summaries. Use the website for the complete list. |
| /jobs, /last, /errors | Recent owned run results, latest result or exceptions. Up to ten short records. |
| /health | Last scheduler start and last completed tick. |
| /pause ID, /resume ID | Opt-in controls. Request a five-minute confirmation token scoped to one owned schedule and version. |
| /confirm TOKEN | Consume once, recheck scope and perform pause/resume through Planner. |
| /stats | Linked operator with read commands enabled. Returns aggregate counts. |

Schedule changes, due reminders and missed occurrences become outbox intents in their respective transactions. Owner events include startup/recovery, missed runs, uncertain/failed delivery and operator changes. Repeated operational alerts are grouped by category and hour. Website settings govern categories, read commands and controls independently. Global maintenance and claims controls require the MFA-protected web console. A connected subscription that requires sign-in generates an action-required event.

The inline menu offers the commands enabled for the user. Pause and Resume show eligible schedules, followed by a single-use confirmation button. Its five-minute validity starts on confirmed delivery. Messages use plain text with no Telegram parse mode. The formatter adds the user’s local time. Commands have bounded result sizes and Activity provides paginated full history. [Security and delivery](TELEGRAM_SECURITY.md)
