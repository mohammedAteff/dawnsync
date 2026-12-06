# Codex subscription warm-ups

The host operator enrolls one account at a time. Accounts displays the exact command, `php artisan dawn:connect USERNAME ACCOUNT_ID`. This creates a new private profile and starts the official Codex CLI device flow. Follow the device link, verify the account in the browser and complete ChatGPT sign-in. Device-code login may need enabling in ChatGPT security settings or by the workspace administrator. Enrollment checks the CLI login status before binding the profile to the owned account. [Codex authentication](https://developers.openai.com/codex/auth/)

**Send warm-up** queues a fixed, read-only Codex task that returns a short morning preparation brief. Approved schedules can run the same task from cron. DawnSync uses the account’s subscription allowance. It supplies no API key, imports no Switcher credentials and makes no private subscription API calls. A clean process exit and a nonempty final response are required to mark a run completed. An interrupted dispatch is uncertain and DawnSync does not resubmit it automatically. Read the brief in Activity. [Non-interactive Codex](https://developers.openai.com/codex/noninteractive/)

## Host requirements

Install a trusted native Codex CLI with device login, ephemeral exec, read-only sandboxing, disabled shell tool and final-message file output. Set DAWNSYNC_CODEX_BINARY to its absolute path if needed. The enrollment command and cron PHP must be able to launch it with proc_open, reach OpenAI over HTTPS, write a private temporary directory and access the enrolled profile. Budget worker time for the five-second login check and 30-second exec timeout. Web PHP returns an owned job receipt immediately after the intent commits. Verify shell and sandbox support and a real account on the intended host.

Each account uses its own CODEX_HOME under storage/app/private/codex. The CLI stores the sign-in credential there. Restrict this directory to the installation operator and service user, keep it outside the document root and exclude it from distributable archives. Preserve this directory securely across releases or re-enroll. Disconnect in Accounts to clear the local profile and invalidate outstanding subscription plans. An already dispatched request can finish. The provider controls remote session revocation.

## Timing and usage

The provider controls limits and window boundaries. DawnSync supports manual timestamped usage observations. It does not read subscription quota or guarantee that a request starts or resets a window. For a manually estimated 300-minute window and 60 minutes remaining at 08:00, the planned warm-up is 04:00. Several selected accounts share that target. Cron cadence, process duration and backlog determine actual dispatch times. [Switcher source analysis](UPSTREAM_ANALYSIS.md)

## Reading a receipt

Activity labels the planned or requested time, worker claim, observed local CLI start and terminal result separately. Completion requires a returned brief. A local process start supplies no provider acceptance timestamp or allowance measurement. The scheduler can claim a request before disconnect. Its original profile remains the only one that request can use. Review an uncertain receipt before starting a new intent.

The tested native CLI was 0.174.0-alpha.17. With an empty profile and a loopback fixture that always returned HTTP 503, one exec produced 30 local HTTP POSTs and logged five reconnects before exiting unsuccessfully. A single DawnSync invocation therefore cannot establish a count of remote requests. Confirm the installed CLI version on the target host.
