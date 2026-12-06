# Upstream behavior observed December 5, 2026

Inspected Lampese/codex-switcher v0.2.20, commit `9dec3c18a856abbb545241ae867c5b5ba9d92fa6`. This release is a desktop engineering reference. The pinned project root has no project-wide license grant. No source or assets were copied. [Pinned tree](https://github.com/Lampese/codex-switcher/tree/9dec3c18a856abbb545241ae867c5b5ba9d92fa6)

| Path in that revision | Observation from source |
|---|---|
| src/components/AccountCard.tsx, src/hooks/useAccounts.ts | Account controls invoke commands and refresh the user-visible state. |
| src/App.tsx, src/lib/autoWarmupPolicy.ts | A client timer checks eligible windows. A local ledger, running-account set, window keys and backoff suppress repeats. A closed desktop is materially different from a server cron. |
| src-tauri/src/commands/oauth.rs, auth/oauth_server.rs, auth/storage.rs, auth/token_refresh.rs under src-tauri/src | Desktop enrollment, local account persistence, authentication refresh and account selection depend on desktop credential state. |
| src-tauri/src/commands/usage.rs | Manual single-account dispatch loads the stored account and calls its adapter. Batch dispatch counts failures. Metadata refresh updates the local record and in-process cache. The UI and tray receive usage snapshots. |
| src-tauri/src/api/usage.rs | Subscription and API-key paths use different request and credential models. The subscription path handles authorization expiry, parses returned window lengths and reset timestamps, and reports failure for unsuccessful responses. A successful request establishes no allowance change. |
| src-tauri/src/types.rs, src-tauri/src/tray.rs | Usage observations feed displayed windows and account/tray state. Missing fields and errors remain distinct from measured usage. |

The README describes a user-operated local switcher. Its description establishes neither delegated web credentials nor independent service rights. No upstream executable was run or account contacted during this analysis. [Capability decisions](INTEGRATION_FEASIBILITY.md)
