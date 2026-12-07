# Personal Telegram bots

Each DawnSync user can connect one dedicated bot without operator approval on the hosted HTTPS site. In Telegram, open Bot & accounts, paste a BotFather token and connect. Open the private chat, press Start, then confirm it on DawnSync. Send a labeled test and check Delivery history. Tokens are encrypted with the Laravel application key. Keep that key private and backed up.

Choose alerts and permissions separately for each account. Under Commands, select the commands to allow, save and publish the menu. In Telegram send /help, then /accounts to switch accounts. A warm-up or schedule change also needs controls enabled for the account and a fresh confirmation. Pausing the bot suspends private commands and notifications. Removing it clears its chat and delivery history.

## Legacy shared installation

These instructions apply only to sites retaining the older shared integration.

On a fresh hosted installation, run `php artisan dawn:owner USERNAME` in a private terminal. Sign in as that operator and verify MFA before opening Settings.

1. On the hosted HTTPS website, sign in as the installation operator or designated Telegram manager. Open **Settings → Telegram connection**. Operators verify their existing MFA when prompted.
2. Paste the BotFather token into **Bot token** and click **Connect bot**. DawnSync verifies the bot with Telegram and displays its username. The saved token is encrypted with the Laravel app key. Keep that key with your private backups.
3. Select **Open @yourbot in Telegram**, press **Start**, then confirm the private chat in DawnSync. The website detects Start automatically. The linking request is valid for ten minutes. If the linking page has closed, use **Get linking code** in Settings.
4. Tap **Open menu** in the bot. Read commands are enabled by default. Enable **Schedule controls** in Settings for Pause and Resume. Each DawnSync user links their own chat and chooses their own options. [Telegram commands](TELEGRAM_COMMANDS.md)

**Hosted delivery.** Set the normal public HTTPS APP_URL during deployment. **Connect bot** registers the webhook and generates its verification secret. A bot already in use at another webhook is reported before changes. Interactive replies are sent immediately. Keep the application cron active for scheduled warm-ups and queued deliveries. When moving the local database to the host, preserve APP_KEY and use **Update token** to activate the hosted webhook. [Telegram webhook registration](https://core.telegram.org/bots/api#setwebhook)

Use **Update token** after rotating the same bot's token in BotFather. **Unlink** removes the individual chat binding. Existing environment-managed installations remain supported. On a fresh hosted installation, the operator created during normal installation has access to bot setup.
