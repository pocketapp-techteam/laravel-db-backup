<?php

namespace PocketApp\DbBackup\Dumpers;

use RuntimeException;
use Symfony\Component\Process\Process;

abstract class Dumper
{
    /** @var array the package's config */
    protected $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    /**
     * Write a plain SQL dump of the connection to $path.
     *
     * @param  array  $db  the connection's config, as DB::connection()->getConfig() gives it
     * @param  string  $path
     */
    abstract public function dump(array $db, $path);

    /**
     * Run a command (an argument list, never through a shell) and fail loudly.
     */
    protected function run(array $command, array $env = [])
    {
        $process = new Process($command, null, $env ?: null, null, (float) ($this->config['timeout'] ?? 3600));
        $process->run();

        if (! $process->isSuccessful()) {
            $error = trim($process->getErrorOutput()) ?: trim($process->getOutput());

            throw new RuntimeException(sprintf(
                '%s exited with code %s: %s',
                basename($command[0]),
                $process->getExitCode(),
                $error !== '' ? $error : 'no output'
            ));
        }
    }

    /**
     * Laravel allows a list of hosts (read/write splitting); dump from the first.
     */
    protected function host(array $db)
    {
        $host = $db['host'] ?? '';

        return is_array($host) ? (string) reset($host) : (string) $host;
    }
}
