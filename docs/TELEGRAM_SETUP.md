# Connect Telegram from Settings

On a fresh hosted installation, run `php artisan dawn:owner USERNAME` in a private terminal. Sign in as that operator and verify MFA before opening Settings.

1. On the hosted HTTPS website, sign in as the installation operator or designated Telegram manager. Open **Settings → Telegram connection**. Operators verify their existing MFA when prompted.
2. Paste the BotFather token into **Bot token** and click **Connect bot**. DawnSync verifies the bot with Telegram and displays its username. The saved token is encrypted with the Laravel app key. Keep that key with your private backups.
3. Select **Open @yourbot in Telegram**, press **Start**, then confirm the private chat in DawnSync. The website detects Start automatically. The linking request is valid for ten minutes. If the linking page has closed, use **Get linking code** in Settings.
4. Tap **Open menu** in the bot. Read commands are enabled by default. Enable **Schedule controls** in Settings for Pause and Resume. Each DawnSync user links their own chat and chooses their own options. [Telegram commands](TELEGRAM_COMMANDS.md)

**Hosted delivery.** Set the normal public HTTPS APP_URL during deployment. **Connect bot** registers the webhook and generates its verification secret. A bot already in use at another webhook is reported before changes. Interactive replies are sent immediately. Keep the application cron active for scheduled warm-ups and queued deliveries. When moving the local database to the host, preserve APP_KEY and use **Update token** to activate the hosted webhook. [Telegram webhook registration](https://core.telegram.org/bots/api#setwebhook)

Use **Update token** after rotating the same bot's token in BotFather. **Unlink** removes the individual chat binding. Existing environment-managed installations remain supported. On a fresh hosted installation, the operator created during normal installation has access to bot setup.
