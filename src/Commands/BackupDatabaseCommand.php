<?php

namespace PocketApp\DbBackup\Commands;

use Illuminate\Console\Command;
use PocketApp\DbBackup\BackupRunner;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'db-backup:run
        {--connection=* : Connection(s) to back up (default: DB_BACKUP_CONNECTIONS or the default connection)}
        {--to=* : Send to these addresses instead of DB_BACKUP_MAIL_TO}
        {--no-mail : Make the zip but don\'t email it}';

    protected $description = 'Dump the database, zip it and email it';

    public function handle(BackupRunner $runner)
    {
        if (! config('db-backup.enabled')) {
            $this->warn('Database backups are turned off (DB_BACKUP_ENABLED=false).');

            return 0;
        }

        $results = $runner->run(
            (array) $this->option('connection'),
            ! $this->option('no-mail'),
            (array) $this->option('to')
        );

        $failed = false;

        foreach ($results as $result) {
            if ($result['ok']) {
                $this->info(sprintf(
                    '[%s] %s (%s)%s',
                    $result['connection'],
                    $result['path'],
                    $result['size'],
                    $result['mailed'] ? ' — emailed to '.implode(', ', $result['recipients']) : ''
                ));

                if ($result['note']) {
                    $this->warn('  '.$result['note']);
                }
            } else {
                $failed = true;
                $this->error(sprintf('[%s] Backup failed: %s', $result['connection'], $result['error']));
            }
        }

        return $failed ? 1 : 0;
    }
}
