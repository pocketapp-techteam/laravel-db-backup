<?php

namespace PocketApp\DbBackup\Dumpers;

use RuntimeException;

/**
 * pg_dump. The password is passed as PGPASSWORD in the child's environment only.
 */
class PostgresDumper extends Dumper
{
    public function dump(array $db, $path)
    {
        $options = $this->config['pgsql'] ?? [];
        $database = (string) ($db['database'] ?? '');

        if ($database === '') {
            throw new RuntimeException('The connection has no database name.');
        }

        $command = [
            $options['binary'] ?? 'pg_dump',
            '--host='.($this->host($db) ?: '127.0.0.1'),
            '--port='.($db['port'] ?? 5432),
            '--username='.($db['username'] ?? ''),
            '--no-password',
            '--format=plain',
            '--file='.$path,
        ];

        foreach ($options['options'] ?? [] as $option) {
            $command[] = $option;
        }

        foreach ($options['exclude_tables'] ?? [] as $table) {
            $command[] = '--exclude-table='.$table;
        }

        $command[] = $database;

        $env = ['PGPASSWORD' => (string) ($db['password'] ?? '')];

        if (! empty($db['sslmode'])) {
            $env['PGSSLMODE'] = $db['sslmode'];
        }

        $this->run($command, $env);
    }
}
