# Setup

## Requirements
PHP 8.1+ (pdo_mysql, openssl, mbstring, fileinfo), MySQL 5.7+ / MariaDB 10.4+, HTTPS. Apache with `.htaccess`
(shared hosting works) or nginx with equivalent rules (deny `config.php`, `lib/`, `db/`, `tools/`, `tests/`, `data/`, `docs/`).

## Install
1. Create an empty database and a user with full rights on it.
2. Upload the repository to the web folder (or deploy from GitHub — below).
3. Open `/install.php`: database details, organisation name, **owner** name, email and password.
   It writes `config.php` (with a random `seal_key`), creates the tables, the owner and their Super Admin role.
4. `install.php` then answers "Not found". Keep `config.php` out of Git; back it up — losing `seal_key` makes sealed
   ID / bank data unreadable.

## Bringing in a new organisation's data
Admin → Modules → **Bring in data** (or Employee master → Bring in all data). Bring in employees with reporting lines first,
then holidays, leave opening balances, salary and pay settings, shifts and weekly offs, and bank and ID details. Each has a
template; a file is checked first and nothing is written until you save; saving the same file again adds nothing. Bank and
ID details wait on the KYC desk for another HR person to verify.

## Backup and restore
Admin → Modules → **Backup & restore** (Super Admin): download an encrypted backup of everything at any time; keep it off the
server and keep the passphrase safe (it is never stored — without it the file cannot be opened). Restoring is for the owner:
the file is checked and loaded into copies first, then replaces the live data in one step, with Undo. Needs PHP's sodium
extension (standard in PHP 8). For nightly backups on the server use `deploy/backup.sh`.

## Background jobs (no cron needed)
Reminders, alerts and the email outbox run by themselves: right after someone opens a page, the site runs whatever is
due (at most once a minute for the whole site, one run of a job at a time). On PHP-FPM and LiteSpeed the visitor never
waits; on servers that cannot hand the page over early, only a few quick jobs run per page. Admin → Modules →
**Background jobs** (Super Admin) shows each job, its last run and result, failures and **Run now**, and switches between
"Pages run them" and "Only cron runs them".

A cron line is optional and runs jobs on time even when nobody is using the site:
```
* * * * *   php /path/tools/jobs.php
```
`php tools/jobs.php --now` runs every job now; `--job=mail` one job. The older one-job scripts (`mail_drain.php`,
`task_remind.php`, `mv_alerts.php`, `vb_repeat.php`, `appr_tick.php`, `qc_alerts.php`, `ct_alerts.php`) still work and
go through the same runner. A job does nothing while its module is off, and every reminder is sent once per item.

## Staging copy
A second folder + database, `config.php` with `'stage' => true`: no email, WhatsApp or notifications leave it and
a Staging bar shows. Use it before switching new modules on in the live site.

## Deploy from GitHub
`.github/workflows/checks.yml` runs on every push and pull request. A deploy workflow (rsync over SSH) can be added
with repository secrets `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_KEY`, `DEPLOY_PATH`; it must exclude `config.php`,
`data/` and `uploads/`.

## Local development
```
mysql -e "CREATE DATABASE wn_dev CHARACTER SET utf8mb4"
php -S 127.0.0.1:8080        # then open http://127.0.0.1:8080/install.php and tick "Local test machine"
```
