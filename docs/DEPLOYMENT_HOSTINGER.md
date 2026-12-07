# Install on Hostinger

Build on a trusted machine using PHP/Composer, Node 24/npm and Python 3.11+. Run `python scripts/release.py` in a committed checkout. The builder archives HEAD in a temporary directory, installs production PHP dependencies and lockfile frontend packages, compiles assets and replaces `release/DawnSync.zip` after validation. The archive comment records the source commit. The builder prints the commit and SHA-256. A PHP-based Composer executable can be specified via COMPOSER_PHAR. The private release tree includes `.env.example` and compiled assets.

1. Extract the ZIP into a versioned private directory. Point the domain document root to its public directory, or put a copy of the public files in public_html. For the copy layout replace public_html/index.php with a PHP front controller that requires the private release’s public/index.php by absolute path. Keep the private release’s own public/build manifest and assets present for Vite lookups. Place .htaccess with the public files.
2. Create a MySQL-compatible database and account scoped to that database. Copy the environment example to a private .env. Set APP_ENV=production, APP_DEBUG=false, APP_URL to the HTTPS origin, SESSION_SECURE_COOKIE=true, DB_CONNECTION=mysql, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD. Enter the measured DAWNSYNC_CRON_MINUTES. Use the same protected configuration across web and cron.
3. Generate APP_KEY once using `php artisan key:generate --force`. Protect and back up that key. Run `php artisan migrate --force`, `php artisan dawn:owner USERNAME`, `php artisan config:cache`, `php artisan view:cache` and `php artisan dawn:preflight`. Set least-privilege file ownership and allow PHP to write storage and bootstrap/cache. Bootstrap output belongs in the operator’s private password manager.
4. In hPanel create one **Custom** cron entry. Use the private worker path and verify the PHP binary in the script. This replaces any previous scheduler job. See [Codex setup](INTEGRATION_FEASIBILITY.md) for the native CLI requirement.

```sh
/bin/bash /home/ACCOUNT/domains/DOMAIN/private/dawnsync/current/bin/dawn-cron
```

Choose each minute if supported, otherwise the measured interval. Approve a near-future daily notification and sign out. Observe two advancing completed ticks, exactly one due dashboard post and one recurrence advance. Verify the Telegram receipt separately when configured. A stopped server cannot alert about itself until recovery.

5. Configure your own bot using [Telegram setup](TELEGRAM_SETUP.md). Confirm the [preflight](HOSTING_PREFLIGHT.md). With no SSH, upload the prebuilt ZIP and arrange private execution of migrations/bootstrap through hosting support or a supported terminal. Keep credentials and interactive bootstrap out of public maintenance scripts.

## Upgrade and rollback

Pause new claims, allow sends to settle and take a restorable database and private configuration backup. Stage a new private release with the same APP_KEY. Preserve or deliberately expire private session storage. Run migration/preflight and switch both document root and cron path to the same release. Check login, assets and completed ticks with claims paused. Review pending work, resume claims, and verify one signed-out reminder. Edit and reapprove each legacy Codex plan that should run. If rollback requires a schema reversal, rehearse the matching DB restore with claims and Telegram paused. The initial migration rollback drops the application tables. [Backup and recovery](BACKUP_AND_RECOVERY.md)
