<?php

namespace PocketApp\DbBackup\Dumpers;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * SQLite: a consistent copy of the database file via VACUUM INTO (SQLite 3.27+),
 * falling back to a plain file copy on older SQLite.
 */
class SqliteDumper extends Dumper
{
    public function dump(array $db, $path)
    {
        $file = (string) ($db['database'] ?? '');

        if ($file === '' || $file === ':memory:') {
            throw new RuntimeException('An in-memory SQLite database can\'t be backed up.');
        }

        if (! is_file($file)) {
            throw new RuntimeException("The SQLite file {$file} doesn't exist.");
        }

        try {
            DB::connection($db['name'] ?? null)->statement('VACUUM INTO ?', [$path]);

            if (is_file($path) && filesize($path) > 0) {
                return;
            }
        } catch (Throwable $e) {
            // Older SQLite: copy the file instead.
        }

        @unlink($path);

        if (! copy($file, $path)) {
            throw new RuntimeException("Couldn't copy {$file}.");
        }
    }
}
