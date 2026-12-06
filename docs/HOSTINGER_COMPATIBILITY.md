# Hostinger compatibility

Provisional target is shared web hosting with PHP 8.3+ CLI and web, MySQL-compatible InnoDB, a private application directory, HTTPS, and one custom cron job. Assets are built elsewhere. Public documentation describes hPanel cron configuration, UTC scheduling and plan-specific limits. The owner’s exact plan has not been measured. [Cron setup](https://www.hostinger.com/support/1583465-how-to-set-up-a-cron-job-at-hostinger/) · [Plan resource limits](https://www.hostinger.com/support/6976044-parameters-and-limits-of-hosting-plans-in-hostinger/)

| Check on the actual plan | Acceptance |
|---|---|
| Both PHP runtimes | Compatible with the locked packages and listed extensions. Verify identical major/minor or explicitly test both. |
| Storage and document root | Web server exposes public files only, private tree stays readable to PHP, storage and bootstrap/cache are writable. |
| Database | InnoDB transactions, foreign keys, row locking, UTC connection semantics, account capacity and connections fit plan. |
| Cron | Verify two advancing completions and one actual due post, configured minimum interval and maximum elapsed time. Test overlap and host termination in staging. |
| Resources | Compare peak memory/time, CPU, database connections, disk and inodes during real bounded ticks to hPanel limits. |
| Connectivity | Inbound HTTPS webhook and outbound TLS to Telegram succeed for a private test chat. |
| SSH and Composer | Confirm access for migrations and owner bootstrap, or arrange provider-assisted/private CLI execution. Build the ZIP offline from the host. |

The application displays configured precision. It advances on actual host ticks and claims no exact wake-time guarantee. [Preflight](HOSTING_PREFLIGHT.md)
