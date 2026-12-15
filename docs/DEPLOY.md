# Deploy

The product is plain PHP 8 + MySQL / MariaDB with no build step. Three ways to run it, then the same steps for all.

## Requirements
- PHP 8.1 or later (8.3 recommended) with pdo_mysql, openssl, mbstring, fileinfo, curl, gd (jpeg, webp), zip.
- MySQL 5.7+ or MariaDB 10.4+, an empty database in `utf8mb4`.
- HTTPS. Uploads up to 20 MB (`upload_max_filesize`, `post_max_size`).
- Cron is optional: the site runs queued email, reminders and alerts after pages (see SETUP.md → Background jobs).

## 1 · Shared hosting (cPanel, hPanel, Plesk)
1. `sh tools/package.sh` → `dist/<slug>-<version>-<commit>.zip` (or download the repository as a ZIP).
2. Upload and extract into the web folder (`public_html`). Apache reads `.htaccess`: HTTPS redirect, internals blocked.
3. Create the database and user; open `https://<domain>/install.php`.
4. Optional: add the cron line from `deploy/crontab.txt` in the host's Cron panel (jobs then run even when nobody uses the site).

## 2 · Docker (any VPS)
```
cp deploy/env.sample .env      # DOMAIN, DB_PASS, DB_ROOT_PASS
docker compose up -d           # app (PHP + Apache), db (MariaDB), cron (jobs), web (Caddy: HTTPS certificate for DOMAIN)
```
Open `https://<DOMAIN>/install.php`; database host **db**, name / user / password as in `.env`. `config.php` is kept in the
`conf` volume, uploads in `uploads`. Update: `git pull && docker compose up -d --build`.

## 3 · VPS with nginx + PHP-FPM
Use `deploy/nginx.conf` inside a TLS `server { }` block (it repeats the `.htaccess` rules), `deploy/php.ini` settings and
`deploy/crontab.txt`. The web user needs write access to the site folder once (install writes `config.php`, then
chmod 600) and to `uploads/`.

## Deploy from GitHub
`.github/workflows/deploy.yml` copies the repository to the server over SSH (rsync) on every push to `main` and by hand
(Actions → Deploy → Run). It does nothing until these repository secrets exist: `DEPLOY_HOST`, `DEPLOY_USER`,
`DEPLOY_KEY` (private key), `DEPLOY_PATH`, optional `DEPLOY_PORT`. It never touches `config.php`, `data/` or `uploads/`.
`.github/workflows/release.yml` attaches the upload ZIP to every `v*` tag.

## Email
In `config.php` (never in Git), one of:
```
'mail_from' => 'hr@<domain>', 'mail_from_name' => '<Organisation> HR',
'mail_smtp_host' => 'smtp.<provider>', 'mail_smtp_port' => 465, 'mail_smtp_secure' => 'ssl',
'mail_smtp_user' => 'hr@<domain>', 'mail_smtp_pass' => '<app password>',
// or Google Workspace: 'mail_google_sa' => '/home/<user>/private/service-account.json' (outside the web folder)
```
Then Email & 2-step → Send a test. Until email works, 2-step sign-in stays off by itself.

## Biometric machines
Machines that push (ADMS / "cloud server") point at `http://<domain>/iclock/` — the one address allowed over plain HTTP.
Register each machine's serial on Biometric devices first; others get an API key (kept only as a hash).

## Backups and restore
`deploy/backup.sh <site> <backup folder>` nightly: database dump, `config.php` (sealing key) and uploads, 30 days.
Restore: import the dump into an empty database, put back `config.php` and `uploads/`, open the site.

## Staging copy
A second folder + database with `'stage' => true` in its `config.php`: nothing is sent (email, WhatsApp, notifications)
and a Staging bar shows. Try updates and new modules there first.

## Updating
Deploy the new code (any way above). Database migrations run by themselves on the first page opened. Take a backup
first. A project made for one organisation takes master updates as in `docs/UPSTREAM.md`.

## Making a project for one organisation
```
php tools/make_client.php "Product name" ../product-folder --modules=all
```
Copies every tracked file (never config.php, data or uploads), sets `config/product.php`, writes the project's README,
`CLIENT.md` (go-live plan) and `docs/UPSTREAM.md`, records the master commit in `client.json`, and makes the first commit.
