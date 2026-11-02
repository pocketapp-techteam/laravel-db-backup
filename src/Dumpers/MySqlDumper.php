<?php

namespace PocketApp\DbBackup\Dumpers;

use RuntimeException;

/**
 * mysqldump / mariadb-dump. The password goes in a temporary option file
 * readable only by this user, never on the command line, where `ps` would show it.
 */
class MySqlDumper extends Dumper
{
    public function dump(array $db, $path)
    {
        $options = $this->config['mysql'] ?? [];
        $database = (string) ($db['database'] ?? '');

        if ($database === '') {
            throw new RuntimeException('The connection has no database name.');
        }

        $credentials = $this->credentialsFile($db);

        try {
            $command = [
                $options['binary'] ?? 'mysqldump',
                '--defaults-extra-file='.$credentials, // must come first
            ];

            if (! empty($db['unix_socket'])) {
                $command[] = '--socket='.$db['unix_socket'];
            } else {
                $command[] = '--host='.($this->host($db) ?: '127.0.0.1');
                $command[] = '--port='.($db['port'] ?? 3306);
                $command[] = '--protocol=TCP';
            }

            if (! empty($db['charset'])) {
                $command[] = '--default-character-set='.$db['charset'];
            }

            foreach ($options['options'] ?? [] as $option) {
                $command[] = $option;
            }

            foreach ($options['exclude_tables'] ?? [] as $table) {
                $command[] = '--ignore-table='.$database.'.'.$table;
            }

            $command[] = '--result-file='.$path;
            $command[] = $database;

            $this->run($command);
        } finally {
            @unlink($credentials);
        }
    }

    protected function credentialsFile(array $db)
    {
        $file = tempnam(sys_get_temp_dir(), 'dbbackup');

        if ($file === false) {
            throw new RuntimeException("Couldn't create a temporary file for the database credentials.");
        }

        chmod($file, 0600);

        $lines = [
            '[client]',
            'user="'.$this->escape($db['username'] ?? '').'"',
            'password="'.$this->escape($db['password'] ?? '').'"',
        ];

        file_put_contents($file, implode(PHP_EOL, $lines).PHP_EOL);

        return $file;
    }

    protected function escape($value)
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $value);
    }
}
