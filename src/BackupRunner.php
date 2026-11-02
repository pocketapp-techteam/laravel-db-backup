<?php

namespace PocketApp\DbBackup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PocketApp\DbBackup\Dumpers\DumperFactory;
use RuntimeException;
use Throwable;
use ZipArchive;

class BackupRunner
{
    /** @var array */
    protected $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    /**
     * Back up each connection and email it. Returns one result per connection.
     *
     * @param  string[]  $connections  empty = DB_BACKUP_CONNECTIONS or the default connection
     * @param  bool  $mail
     * @param  string[]  $recipients  empty = DB_BACKUP_MAIL_TO
     * @return array[]
     */
    public function run(array $connections = [], $mail = true, array $recipients = [])
    {
        $connections = $connections ?: $this->list($this->config['connections'] ?? '');
        $connections = $connections ?: [config('database.default')];
        $recipients = $recipients ?: $this->list($this->config['mail']['to'] ?? '');

        $this->ensureDirectory($this->backupPath());

        $results = [];

        foreach ($connections as $connection) {
            $results[] = $this->backup($connection, $mail, $recipients);
        }

        $this->cleanup();

        return $results;
    }

    protected function backup($connection, $mail, array $recipients)
    {
        $started = microtime(true);
        $workDir = $this->backupPath().DIRECTORY_SEPARATOR.'.tmp-'.Str::random(12);
        $result = [
            'connection' => $connection,
            'ok' => false,
            'path' => null,
            'size' => null,
            'mailed' => false,
            'recipients' => $recipients,
            'note' => null,
            'error' => null,
        ];

        try {
            $dbConfig = DB::connection($connection)->getConfig();
            $driver = $dbConfig['driver'] ?? 'unknown';
            $database = $dbConfig['database'] ?? $connection;

            $this->ensureDirectory($workDir);

            $sqlName = $this->baseName($connection, $database).'.sql';
            $sqlPath = $workDir.DIRECTORY_SEPARATOR.$sqlName;

            DumperFactory::make($driver, $this->config)->dump($dbConfig, $sqlPath);

            if (! is_file($sqlPath) || filesize($sqlPath) === 0) {
                throw new RuntimeException('The dump came out empty.');
            }

            $zipPath = $this->backupPath().DIRECTORY_SEPARATOR.basename($sqlName, '.sql').'.zip';
            $this->zip($sqlPath, $sqlName, $zipPath);

            $result['ok'] = true;
            $result['path'] = $zipPath;
            $result['size'] = $this->humanSize(filesize($zipPath));

            if ($mail && $recipients) {
                $result['note'] = $this->mailBackup($recipients, $connection, $driver, $database, $zipPath, microtime(true) - $started);
                $result['mailed'] = true;

                if ((int) ($this->config['keep_days'] ?? 7) === 0 && $result['note'] === null) {
                    @unlink($zipPath);
                }
            } elseif ($mail) {
                $result['note'] = 'No recipients set (DB_BACKUP_MAIL_TO), so nothing was emailed.';
            }

            Log::info('Database backup made', ['connection' => $connection, 'file' => $zipPath, 'size' => $result['size']]);
        } catch (Throwable $e) {
            $result['ok'] = false;
            $result['error'] = $e->getMessage();

            Log::error('Database backup failed', ['connection' => $connection, 'exception' => $e]);

            if ($mail && $recipients && ($this->config['mail']['notify_on_failure'] ?? true)) {
                $this->mailFailure($recipients, $connection, $e);
            }
        } finally {
            $this->removeDirectory($workDir);
        }

        return $result;
    }

    protected function zip($sqlPath, $sqlName, $zipPath)
    {
        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Couldn't create {$zipPath}.");
        }

        $zip->addFile($sqlPath, $sqlName);

        $password = (string) ($this->config['zip_password'] ?? '');

        if ($password !== '') {
            if (! method_exists($zip, 'setEncryptionName') || ! defined('ZipArchive::EM_AES_256')) {
                $zip->close();
                @unlink($zipPath);

                throw new RuntimeException('This PHP build can\'t encrypt zips (needs libzip 1.2+). Unset DB_BACKUP_ZIP_PASSWORD or update PHP\'s zip extension.');
            }

            $zip->setPassword($password);
            $zip->setEncryptionName($sqlName, ZipArchive::EM_AES_256, $password);
        }

        // Highest compression where this PHP supports choosing it.
        if (method_exists($zip, 'setCompressionName')) {
            $zip->setCompressionName($sqlName, ZipArchive::CM_DEFLATE, 9);
        }

        if (! $zip->close()) {
            throw new RuntimeException("Couldn't write {$zipPath}.");
        }
    }

    /**
     * @return string|null a note when the zip was too big to attach
     */
    protected function mailBackup(array $recipients, $connection, $driver, $database, $zipPath, $seconds)
    {
        $bytes = filesize($zipPath);
        $limit = (float) ($this->config['mail']['max_attachment_mb'] ?? 20) * 1024 * 1024;
        $attach = $limit <= 0 || $bytes <= $limit;

        $lines = [
            'Database backup for '.config('app.name').' ('.config('app.env').').',
            '',
            'Server:      '.gethostname(),
            'App URL:     '.config('app.url'),
            'Connection:  '.$connection.' ('.$driver.')',
            'Database:    '.$database,
            'File:        '.basename($zipPath),
            'Size:        '.$this->humanSize($bytes),
            'SHA-256:     '.hash_file('sha256', $zipPath),
            'Took:        '.round($seconds, 1).'s',
            'Made at:     '.date('Y-m-d H:i:s T'),
            'Encrypted:   '.((string) ($this->config['zip_password'] ?? '') !== '' ? 'yes (AES-256 zip)' : 'no'),
        ];

        $note = null;

        if (! $attach) {
            $note = 'The zip is larger than the '.$this->humanSize($limit).' attachment limit, so it isn\'t attached. It\'s on the server at '.$zipPath;
            $lines[] = '';
            $lines[] = $note;
        }

        $subject = $this->subject('Database backup: '.basename((string) $database).' — '.date('Y-m-d H:i'));

        $this->mailer()->raw(implode("\n", $lines)."\n", function ($message) use ($recipients, $subject, $attach, $zipPath) {
            $message->to($recipients)->subject($subject);

            if ($attach) {
                $message->attach($zipPath, ['as' => basename($zipPath), 'mime' => 'application/zip']);
            }
        });

        return $note;
    }

    protected function mailFailure(array $recipients, $connection, Throwable $e)
    {
        $body = implode("\n", [
            'The database backup for '.config('app.name').' ('.config('app.env').') FAILED.',
            '',
            'Server:      '.gethostname(),
            'App URL:     '.config('app.url'),
            'Connection:  '.$connection,
            'When:        '.date('Y-m-d H:i:s T'),
            '',
            'Error:',
            $e->getMessage(),
        ])."\n";

        try {
            $this->mailer()->raw($body, function ($message) use ($recipients) {
                $message->to($recipients)->subject($this->subject('FAILED: database backup'));
            });
        } catch (Throwable $mailError) {
            Log::error('Database backup failure email could not be sent', ['exception' => $mailError]);
        }
    }

    protected function mailer()
    {
        $name = $this->config['mail']['mailer'] ?? null;

        return $name ? Mail::mailer($name) : Mail::mailer();
    }

    protected function subject($text)
    {
        $prefix = trim((string) ($this->config['mail']['subject_prefix'] ?? '[DB Backup]'));

        return trim($prefix.' '.config('app.name').' ('.config('app.env').') — '.$text);
    }

    /**
     * Delete zips older than keep_days.
     */
    public function cleanup()
    {
        $days = (int) ($this->config['keep_days'] ?? 7);

        if ($days <= 0) {
            return;
        }

        $cutoff = time() - $days * 86400;

        foreach (glob($this->backupPath().DIRECTORY_SEPARATOR.'*.zip') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }

    protected function backupPath()
    {
        return rtrim($this->config['path'] ?? storage_path('app/db-backups'), '/\\');
    }

    protected function baseName($connection, $database)
    {
        $database = $connection === $database ? '' : '_'.basename((string) $database);

        return Str::slug((string) config('app.name', 'laravel')).'_'.Str::slug($connection.$database, '_').'_'.date('Y-m-d_His');
    }

    protected function list($value)
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map('trim', $value)));
        }

        return array_values(array_filter(array_map('trim', explode(',', (string) $value))));
    }

    protected function ensureDirectory($path)
    {
        if (! is_dir($path) && ! @mkdir($path, 0750, true) && ! is_dir($path)) {
            throw new RuntimeException("Couldn't create the backup folder {$path}.");
        }
    }

    protected function removeDirectory($path)
    {
        if (! is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $file = $path.DIRECTORY_SEPARATOR.$name;
            is_dir($file) ? $this->removeDirectory($file) : @unlink($file);
        }

        @rmdir($path);
    }

    protected function humanSize($bytes)
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 1).' '.$units[$i];
    }
}
