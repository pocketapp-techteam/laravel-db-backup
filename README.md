# pocketapp/laravel-db-backup

Dumps a Laravel app's database, zips it (optionally AES-256 encrypted) and emails the zip as an attachment to **phpteam@pocketapp.co.uk**, every night at 02:00 by default. If a backup fails, the same address gets a failure email.

Works on **Laravel 8, 9, 10, 11, 12 and 13** (PHP 7.3+). Supports **MySQL, MariaDB, PostgreSQL and SQLite**.

## Requirements

- PHP's `zip` extension (`php -m | grep zip`)
- The dump tool on the server: `mysqldump` (or `mariadb-dump`) for MySQL/MariaDB, `pg_dump` for PostgreSQL. SQLite needs nothing.
  - Ubuntu/Debian: `sudo apt install default-mysql-client` or `postgresql-client`
- Mail already set up in the app (`MAIL_*` in `.env`)
- Laravel's scheduler running from cron (most apps already have this):
  ```
  * * * * * cd /path-to-app && php artisan schedule:run >> /dev/null 2>&1
  ```

## Install

### From Git (recommended)

The package lives in the private repo `git@github.com:pocketapp-techteam/laravel-db-backup.git`. In each app:

```bash
composer config repositories.db-backup vcs git@github.com:pocketapp-techteam/laravel-db-backup.git
composer require pocketapp/laravel-db-backup:^1.0
```

That pulls over SSH, so the machine needs an SSH key with access to the repo (your own, or a read-only deploy key on servers).

### From Git over HTTPS (username + token)

For a server or CI without an SSH key. GitHub doesn't accept account passwords here, so the "password" is a token:

1. Create a fine-grained token at GitHub → Settings → Developer settings → Personal access tokens → Fine-grained tokens (https://github.com/settings/personal-access-tokens/new):
   - **Resource owner:** `pocketapp-techteam` (the organisation may have to approve the token)
   - **Repository access:** only `laravel-db-backup`
   - **Permissions:** Contents → Read-only
2. Give Composer your GitHub username and the token:

   ```bash
   # this project only: writes auth.json, which must be in .gitignore
   composer config http-basic.github.com <github-username> <token>

   # or once for every project on this machine
   composer config --global http-basic.github.com <github-username> <token>
   ```

3. Add the repo by its HTTPS URL and install:

   ```bash
   composer config repositories.db-backup vcs https://github.com/pocketapp-techteam/laravel-db-backup.git
   composer require pocketapp/laravel-db-backup:^1.0
   ```

On CI, Forge or Envoyer, set the credentials as an environment variable instead of a file:

```bash
COMPOSER_AUTH='{"http-basic":{"github.com":{"username":"<github-username>","password":"<token>"}}}'
```

If Composer still asks for credentials, have it clone with git instead of reading through GitHub's API (git uses the same `http-basic` credentials). Edit the app's `composer.json`:

```json
"repositories": {
    "db-backup": {
        "type": "vcs",
        "url": "https://github.com/pocketapp-techteam/laravel-db-backup.git",
        "no-api": true
    }
}
```

Never put the token in the repository URL itself (`https://user:token@github.com/...`), because `composer.json` and `composer.lock` are committed.

### From a local folder

```bash
composer config repositories.db-backup path ../laravel-db-backup
composer require pocketapp/laravel-db-backup:@dev
```

### From a zip (no Git)

Copy the folder into the app as `packages/laravel-db-backup`, then:

```bash
composer config repositories.db-backup path packages/laravel-db-backup
composer require pocketapp/laravel-db-backup:@dev
```

Laravel picks up the service provider by itself. Nothing else is needed: the backup is scheduled daily at 02:00 and goes to phpteam@pocketapp.co.uk.

## Try it

```bash
php artisan db-backup:run --to=you@pocketapp.co.uk   # send a test to yourself
php artisan db-backup:run --no-mail                  # just make the zip
php artisan db-backup:run                            # the real thing
php artisan schedule:list                            # Laravel 9+: check it's scheduled
```

The zip is kept in `storage/app/db-backups` for 7 days.

## Settings (`.env`)

All optional.

| Variable | Default | What it does |
| --- | --- | --- |
| `DB_BACKUP_ENABLED` | `true` | Set `false` on local/staging |
| `DB_BACKUP_MAIL_TO` | `phpteam@pocketapp.co.uk` | Recipients, comma-separated |
| `DB_BACKUP_MAILER` | app default | A mailer from `config/mail.php` |
| `DB_BACKUP_SUBJECT_PREFIX` | `[DB Backup]` | Email subject prefix |
| `DB_BACKUP_ZIP_PASSWORD` | none | Encrypt the zip with AES-256 (**recommended**) |
| `DB_BACKUP_MAX_ATTACHMENT_MB` | `20` | Over this, the email says where the zip is instead of attaching it |
| `DB_BACKUP_NOTIFY_ON_FAILURE` | `true` | Email on failure |
| `DB_BACKUP_CONNECTIONS` | default connection | e.g. `mysql,reporting` |
| `DB_BACKUP_CRON` | `0 2 * * *` | When to run (cron expression) |
| `DB_BACKUP_TIMEZONE` | app timezone | e.g. `Europe/London` |
| `DB_BACKUP_SCHEDULE_ENABLED` | `true` | `false` = only run it by hand |
| `DB_BACKUP_ON_ONE_SERVER` | `false` | `true` behind a load balancer (needs a shared cache) |
| `DB_BACKUP_KEEP_DAYS` | `7` | Days to keep local zips; `0` = delete once emailed |
| `DB_BACKUP_PATH` | `storage/app/db-backups` | Where zips go |
| `DB_BACKUP_TIMEOUT` | `3600` | Seconds a dump may take |
| `DB_BACKUP_MYSQLDUMP` | `mysqldump` | Full path, or `mariadb-dump` |
| `DB_BACKUP_PG_DUMP` | `pg_dump` | Full path to pg_dump |

To change dump options or leave tables out (`sessions`, `cache`, `jobs`, …), publish the config:

```bash
php artisan vendor:publish --tag=db-backup-config
```

and edit `config/db-backup.php` (`mysql.exclude_tables`, `mysql.options`, …).

## Opening an encrypted backup

Use 7-Zip, Keka or `7z x backup.zip`, then enter the password. macOS's built-in Archive Utility can't open AES zips.

## Restoring

```bash
mysql -u USER -p DATABASE < backup.sql
psql -U USER -d DATABASE -f backup.sql
# SQLite: the .sql file inside the zip is the database file itself; copy it into place
```

## Notes

- **Size:** Gmail and Microsoft 365 refuse messages over about 20–25 MB. A bigger zip stays on the server, and the email gives its path. Leave out log/session tables to keep the zip small.
- **Security:** the MySQL password goes in a temporary file only the app's user can read (deleted right after), and the PostgreSQL password in the dump's environment, so neither shows up in `ps`. The dump travels by email, so set `DB_BACKUP_ZIP_PASSWORD` and share the password with the team separately.
- **MySQL 8 client against an older server:** if mysqldump complains about `column_statistics`, add `'--column-statistics=0'` to `mysql.options` in the published config.
- **Logs:** each backup and failure is written to the app's log.
