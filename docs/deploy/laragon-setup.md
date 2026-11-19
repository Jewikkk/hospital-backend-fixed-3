# Laragon + MySQL Local Setup — Collaboration Guide

Goal: every developer clones this repo and gets the **same MySQL-backed environment** locally via Laragon, instead of SQLite.
Tested on Windows 11 with Laragon (Apache 2.4.68, MySQL 8.4.3, PHP 8.5.12) and Node 26.

> This guide documents exactly how the shared dev machine was set up on 2026-11-18. Follow it on your own machine to match.

## 1. Prerequisites

- [Laragon](https://laragon.org/) (full install) with **MySQL 8.x** and **PHP 8.4+** selected in `Laragon → PHP → switch` / `Laragon → MySQL → switch`
- Composer, Node.js (LTS) on PATH
- This repo cloned: `git clone https://github.com/Jewikkk/hospital-backend-fixed-3.git`

## 2. Free port 3306 (only if another MySQL already owns it)

Laragon's MySQL cannot start while another MySQL listens on 3306. On the shared machine, a Windows service called **MySQL80** (MySQL Server 8.0, install dir `C:\Program Files\MySQL\MySQL Server 8.0`) owned the port. We stopped it as Administrator:

```powershell
# elevated (Run as administrator)
Stop-Service MySQL80 -Force
Set-Service MySQL80 -StartupType Manual
```

- `StartupType Manual` (not Disabled) is deliberate: nothing breaks, MySQL80 simply no longer grabs 3306 at every reboot.
- To revert later: `Set-Service MySQL80 -StartupType Automatic` (you must then change `DB_PORT` in `.env` or re-resolve the 3306 conflict).

Then start Laragon's MySQL: open **Laragon → click Start (MySQL)** or run:

```powershell
Start-Process 'C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe' `
  -ArgumentList '--defaults-file=C:\laragon\bin\mysql\mysql-8.4.3-winx64\my.ini' -WindowStyle Hidden
```

## 3. Allow triggers under binary logging (required for migrations)

MySQL 8 enables binary logging by default. Migration `2026_09_06_000001_add_audit_integrity_to_activity_logs` creates a `BEFORE DELETE` trigger (`activity_logs_no_delete`), which fails for non-`SUPER` users with:

```
SQLSTATE[HY000]: General error: 1419 You do not have the SUPER privilege and binary logging is enabled
```

Fix (once per machine): add this line under `[mysqld]` in `C:\laragon\bin\mysql\mysql-8.4.3-winx64\my.ini` and restart Laragon MySQL:

```ini
[mysqld]
log_bin_trust_function_creators=1
```

Keep a backup of `my.ini` before editing (`my.ini.bak-YYYYMMDD`). It does not weaken production: use this only on dev machines; production (`docs/deploy/hostforge.md`) sets its own server flags.

## 4. Create the database and the `hims_app` user

Run as MySQL root (Laragon default: empty password):

```sql
CREATE DATABASE IF NOT EXISTS hospital_hims CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'hims_app'@'localhost' IDENTIFIED BY '<generate-a-strong-password>';
CREATE USER IF NOT EXISTS 'hims_app'@'127.0.0.1' IDENTIFIED BY '<generate-a-strong-password>';

-- ALL PRIVILEGES on the one schema only: migrations need DDL (CREATE/ALTER/DROP/TRIGGER).
-- Do NOT grant on *.* and never use root in .env.
GRANT ALL PRIVILEGES ON hospital_hims.* TO 'hims_app'@'localhost';
GRANT ALL PRIVILEGES ON hospital_hims.* TO 'hims_app'@'127.0.0.1';
FLUSH PRIVILEGES;
```

Generate a password with: `php -r "echo bin2hex(random_bytes(16));"`

## 5. Configure `.env` (never committed — it is gitignored)

```powershell
copy .env.example .env
php artisan key:generate
```

Set at minimum:

```ini
APP_NAME=HIMS
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=hospital_hims
DB_USERNAME=hims_app
DB_PASSWORD=<the password from step 4>

MAIL_MAILER=log            # dev: mails are written to storage/logs/laravel.log
MYSQLDUMP_PATH=C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysqldump.exe
MYSQL_PATH=C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysql.exe
```

Also set `BACKUP_ENCRYPTION_KEY=base64:...` once per machine (`php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"`) if you want Admin → Backup & Restore to work locally. Leave `REAL_ADMIN_EMAIL` blank unless you want a real (non-demo) admin seeded — see step 7.

## 6. Install, migrate, seed

```powershell
composer install
npm install
php artisan migrate:fresh --seed --force   # NOT idempotent — always migrate:fresh
npm run build
```

`migrate:fresh --seed` loads the demo dataset (12 users, 18 patients, 47 admissions, 14 invoices, 16 payments, 8 claims, 15 lab requests, …).

## 7. Demo logins (all share password `password`)

| Account | Role |
|---|---|
| `admin@hospital.com` | System Administrator |
| `jane.smith@hospital.com` | Billing Officer |
| `ana.lopez@hospital.com` | Claims Officer |
| `analyst.demo@hospital.com` | Data Analyst |

`Michael Tan` is seeded Locked on purpose (demo of account state). MFA enforcement is off in the seeder so these accounts reach the app directly. Set `REAL_ADMIN_EMAIL`/`REAL_ADMIN_PASSWORD` in `.env` before seeding if you want a real admin account as well.

## 8. Run

```powershell
composer dev     # server + queue + pail + vite (or: php artisan serve + npm run dev)
```

Open http://127.0.0.1:8000 → sign in with a demo account above.

## 9. Housekeeping notes (shared machine, configured 2026-11-18)

- `.env` contains real credentials — keep it out of git. Collaboration happens via **this repo + these steps**, not via shared secrets.
- Laragon MySQL is managed by Laragon (`Laragon → Start All`). A manually started `mysqld.exe` from step 2 will not restart on its own after a reboot — use the Laragon panel instead.
- Windows Event/config records changed on the shared machine: MySQL80 service `Manual`, `log_bin_trust_function_creators=1` in Laragon `my.ini` (backup saved as `my.ini.bak-20261118`), database `hospital_hims`, user `hims_app`.
- The HR1/Core HR inbound sync (`HR1_DB_*` in `.env`) points at a different team's `hr3_system` database — leave it as-is; the "Sync HR1" button will fail harmlessly if that DB is absent.
