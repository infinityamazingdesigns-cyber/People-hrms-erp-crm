# {{NAME}}

People, HR, payroll, ERP and CRM for the organisation — ready to deploy. Built from the WorkNest HR master
({{VER}}, commit {{COMMIT}}); every module is included and the installer switches on: **{{MODS}}**.

## Deploy in one of three ways
| Way | When | Steps |
|---|---|---|
| **Shared hosting** (cPanel / hPanel) | PHP 8.1+ and MySQL on the host | Upload the files (or the ZIP from `sh tools/package.sh`), create an empty database, open `/install.php`. |
| **Docker** | A VPS or any server with Docker | `cp deploy/env.sample .env`, edit it, `docker compose up -d`, open `https://<DOMAIN>/install.php` (database host `db`). |
| **VPS** (nginx + PHP-FPM) | You run the server | `deploy/nginx.conf`, PHP 8.3 with pdo_mysql, gd, zip, curl, mbstring, openssl; crontab from `deploy/crontab.txt`. |

Full guide: [docs/DEPLOY.md](docs/DEPLOY.md) · Go-live plan: [CLIENT.md](CLIENT.md) · Modules: [docs/MODULES.md](docs/MODULES.md) ·
Security: [docs/SECURITY.md](docs/SECURITY.md) · Updates from the master: [docs/UPSTREAM.md](docs/UPSTREAM.md)

## After install
Sign in as the owner (the permanent Super Admin) → **Project guide**: the go-live checklist closes each line by itself.

## Developing
```
php tests/run.php          # tests (needs a local MySQL / MariaDB; see tests/README.md)
python3 tools/guard.py     # must say "clean" before every commit — no organisation data or secrets in Git
sh tools/package.sh        # dist/{{SLUG}}-<version>.zip to upload
```
