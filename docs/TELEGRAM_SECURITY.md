# Telegram security and delivery

The webhook verifies Telegram’s secret header with a constant-time comparison. It accepts private messages from a matching numeric sender/chat, skips bot senders, limits command text and throttles each sender. Each update ID is inserted transactionally before dispatch. Linking uses a 128-bit random request stored as a digest. Applying a valid code on Telegram still requires signed-in website confirmation and a pending binding.

The outbox ties each intent to that binding. Before sending it checks confirmation, suspension, category and any schedule version/ownership requirements. Unlinking or suspension removes queued binding records. A delivery that has already crossed the dispatch boundary can still arrive. Read commands and controls have separate preferences. One-use control tokens expire five minutes after confirmed prompt delivery and cannot approve edits.

The worker sends up to six messages, starts no new send after an eight-second budget and uses a four-second request timeout. It writes a sending lease before the network call. A successful response must identify the actual chat and message. A definitive rejection fails. A confirmed 429 observes retry_after with backoff and a three-attempt maximum. A timeout, malformed success, server-side error or expired sending lease becomes uncertain. Reconcile by inspecting the private chat. The worker suppresses automatic redelivery of uncertain messages.

A failure delivering an alert leaves the original dashboard outcome intact. The operator view exposes identifiers and states without raw provider messages or secrets. [SendMessage](https://core.telegram.org/bots/api#sendmessage) · [Retry parameters](https://core.telegram.org/bots/api#responseparameters)
