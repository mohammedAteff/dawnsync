# DawnSync

DawnSync is a Laravel application for scheduling personal reminders. It can post reminders to its dashboard while you are signed out and supports optional Telegram delivery and Codex warm-ups.

This repository starts from the deployed release archive, which identifies its upstream source as `7bd6b203f117ec922e5caf7f62f976cb105286eb`. It includes the PHP application, migrations, Composer lockfile, compiled frontend assets, and operator documentation. The frontend build source and automated test suite are absent from this archive.

## Run locally

Install PHP 8.3 or newer, Composer, and the PHP SQLite extension. From a fresh checkout, run these commands in Bash.

```sh
composer install --no-dev --prefer-dist
cp .env.example .env
touch database/database.sqlite
php artisan key:generate
php artisan migrate
php artisan serve
```

Open `http://localhost:8000` to create an account. To run the scheduler during local testing, run `php artisan schedule:work` in another terminal.

For a hosted installation, see the [Hostinger deployment guide](docs/DEPLOYMENT_HOSTINGER.md) and [hosting preflight](docs/HOSTING_PREFLIGHT.md). The deployment guide’s build step refers to the full upstream checkout. This import already includes the compiled assets.
