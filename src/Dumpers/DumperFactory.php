<?php

namespace PocketApp\DbBackup\Dumpers;

use RuntimeException;

class DumperFactory
{
    /**
     * @param  string  $driver
     * @param  array  $config  the package's config
     * @return Dumper
     */
    public static function make($driver, array $config)
    {
        switch ($driver) {
            case 'mysql':
            case 'mariadb':
                return new MySqlDumper($config);
            case 'pgsql':
                return new PostgresDumper($config);
            case 'sqlite':
                return new SqliteDumper($config);
        }

        throw new RuntimeException("Backing up a '{$driver}' database isn't supported (mysql, mariadb, pgsql and sqlite are).");
    }
}
