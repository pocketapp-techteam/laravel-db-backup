<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Turn backups on or off
    |--------------------------------------------------------------------------
    | When false, `php artisan db-backup:run` does nothing and nothing is
    | scheduled. Handy for local and staging environments.
    */
    'enabled' => env('DB_BACKUP_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Connections to back up
    |--------------------------------------------------------------------------
    | Comma-separated names from config/database.php. Empty = the default
    | connection. Supported drivers: mysql, mariadb, pgsql, sqlite.
    */
    'connections' => env('DB_BACKUP_CONNECTIONS', ''),

    /*
    |--------------------------------------------------------------------------
    | Who gets the backup
    |--------------------------------------------------------------------------
    */
    'mail' => [
        // Comma-separated list of recipients.
        'to' => env('DB_BACKUP_MAIL_TO', 'phpteam@pocketapp.co.uk'),

        // A mailer from config/mail.php; null = the app's default mailer.
        'mailer' => env('DB_BACKUP_MAILER'),

        'subject_prefix' => env('DB_BACKUP_SUBJECT_PREFIX', '[DB Backup]'),

        // Most mail providers refuse messages over ~20-25 MB. A bigger zip is
        // kept on disk and the email says where, without the attachment.
        'max_attachment_mb' => env('DB_BACKUP_MAX_ATTACHMENT_MB', 20),

        // Email the recipients when a backup fails.
        'notify_on_failure' => env('DB_BACKUP_NOTIFY_ON_FAILURE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Zip
    |--------------------------------------------------------------------------
    | Set a password to encrypt the zip with AES-256 (recommended, since the
    | dump travels by email). Open it with 7-Zip, Keka or `7z x file.zip`;
    | macOS Archive Utility can't open AES zips.
    */
    'zip_password' => env('DB_BACKUP_ZIP_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Local copies
    |--------------------------------------------------------------------------
    | Zips are written here and kept for `keep_days` days. 0 = delete each zip
    | as soon as it has been emailed.
    */
    'path' => env('DB_BACKUP_PATH', storage_path('app/db-backups')),

    'keep_days' => env('DB_BACKUP_KEEP_DAYS', 7),

    // Seconds a single dump may run.
    'timeout' => env('DB_BACKUP_TIMEOUT', 3600),

    /*
    |--------------------------------------------------------------------------
    | Schedule
    |--------------------------------------------------------------------------
    | Registered with Laravel's scheduler, so the server needs the usual cron:
    | * * * * * cd /path-to-app && php artisan schedule:run >> /dev/null 2>&1
    */
    'schedule' => [
        'enabled' => env('DB_BACKUP_SCHEDULE_ENABLED', true),
        'cron' => env('DB_BACKUP_CRON', '0 2 * * *'), // daily at 02:00
        'timezone' => env('DB_BACKUP_TIMEZONE'),
        // Needs a shared cache (redis, database, memcached) when true.
        'on_one_server' => env('DB_BACKUP_ON_ONE_SERVER', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Dump tools
    |--------------------------------------------------------------------------
    */
    'mysql' => [
        // e.g. /usr/bin/mysqldump, or mariadb-dump on newer MariaDB servers.
        'binary' => env('DB_BACKUP_MYSQLDUMP', 'mysqldump'),
        'options' => [
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--no-tablespaces',
            // Skips the global read lock MySQL 8.0.32+ takes on GTID servers, which
            // needs RELOAD. MySQL only: remove it if the binary is mariadb-dump.
            '--set-gtid-purged=OFF',
        ],
        // Table names to leave out, e.g. ['sessions', 'cache', 'jobs'].
        'exclude_tables' => [],
    ],

    'pgsql' => [
        'binary' => env('DB_BACKUP_PG_DUMP', 'pg_dump'),
        'options' => [
            '--no-owner',
            '--no-acl',
        ],
        'exclude_tables' => [],
    ],

];
