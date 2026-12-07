# Codex subscription warm-ups

In Accounts, select a record and choose **Connect ChatGPT**. Open the OpenAI device page from DawnSync, enter the displayed code and sign in to the intended subscription. Only approve a request you started. Some workspaces restrict device sign-in. Each pending request expires after 12 minutes and stores its temporary code encrypted. The worker binds the profile only after the CLI confirms a ChatGPT identity and the account still belongs to the requester. [Codex authentication](https://developers.openai.com/codex/auth/)

**Send warm-up** queues a read-only Codex task with the one-word prompt “Thanks”. Approved schedules can run the same task from cron. DawnSync uses the account’s subscription allowance. It supplies no API key, imports no Switcher credentials and makes no private subscription API calls. A clean process exit and a nonempty final response are required to mark a run completed. An interrupted dispatch is uncertain and DawnSync does not resubmit it automatically. Read the response in Activity. [Non-interactive Codex](https://developers.openai.com/codex/noninteractive/)

## Host requirements


On Hostinger, replace the existing scheduler entry with this custom command every minute. Substitute the absolute application directory.

    /bin/bash /path/to/private/application/bin/dawn-cron

The script runs the scheduler, sign-in and usage workers concurrently. It allows proc_open only for these CLI invocations and preserves other PHP restrictions. Keep web process execution disabled. Allow up to 570 seconds for device approval. The native CLI can also be installed at ../bin/codex-0.174.0 relative to the application. Web and cron users must share private storage and the lock cache.
Install a trusted native Codex CLI with device login, ephemeral exec, read-only sandboxing, disabled shell tool and final-message file output. Set DAWNSYNC_CODEX_BINARY to its absolute path if needed. The enrollment command and cron PHP must be able to launch it with proc_open, reach OpenAI over HTTPS, write a private temporary directory and access the enrolled profile. Budget worker time for the five-second login check and 30-second exec timeout. Web PHP returns an owned job receipt immediately after the intent commits. Verify shell and sandbox support and a real account on the intended host.

Each account uses its own CODEX_HOME under storage/app/private/codex. The CLI stores the sign-in credential there. Restrict this directory to the installation operator and service user, keep it outside the document root and exclude it from distributable archives. Preserve this directory securely across releases or re-enroll. Disconnect in Accounts to clear the local profile and invalidate outstanding subscription plans. An already dispatched request can finish. The provider controls remote session revocation.

## Timing and usage

The provider controls limits and window boundaries. DawnSync reads account/rateLimits/read through the [Codex app server](https://developers.openai.com/codex/app-server/) on connection, on each minute while active as worker capacity allows and after warm-ups. A failed read keeps the last observation and schedules a new read in five minutes. A warm-up cannot guarantee a window reset. Manual accounts support timestamped observations. For a manually estimated 300-minute window and 60 minutes remaining at 08:00, the planned warm-up is 04:00. Several selected accounts share that target. Cron cadence, process duration and backlog determine actual dispatch times. [Switcher source analysis](UPSTREAM_ANALYSIS.md)

## Automatic reset warm-ups

Enable reset warm-ups separately on each connected account. A new enrollment starts with this option off. Scheduled jobs still follow the approved civil recurrence. Every minute the usage worker processes up to 50 due accounts, starting new reads for up to 35 seconds. Slow checks or queued work can delay a reading. Errors keep the previous reading. An authorization error triggers one forced credential refresh for the read. A failed authorization requires a new device sign-in. Reconnecting clears the old profile and synced readings, disables reset warm-ups and requires fresh schedule approval.

A provider reading at most 90 seconds old must place the account in the first five minutes of its session window, or its weekly window when there is no session window. Exhausted windows, paused accounts, maintenance, pending work and imminent approved Codex schedules suppress the automatic request. Successful or uncertain requests impose a one-hour cooldown for reset automation. A unique record per enrollment, window type, duration and reset time prevents repeat dispatch. DawnSync never retries a warm-up with an uncertain result. A missed window is skipped.

The provider determines whether a reset is visible before any usage occurs. DawnSync never spends a reset credit. The Usage section and Telegram show the credit balance only when reported. Enable usage alerts under Telegram to receive low allowance, exhaustion and reset messages.

## Reading a receipt

Activity labels the planned or requested time, worker claim, observed local CLI start and terminal result separately. Completion requires a returned response. A local process start supplies no provider acceptance timestamp or allowance measurement. The scheduler can claim a request before disconnect. Its original profile remains the only one that request can use. Review an uncertain receipt before starting a new intent.

The tested native CLI was 0.174.0-alpha.17. With an empty profile and a loopback fixture that always returned HTTP 503, one exec produced 30 local HTTP POSTs and logged five reconnects before exiting unsuccessfully. A single DawnSync invocation therefore cannot establish a count of remote requests. Confirm the installed CLI version on the target host.
