<?php

namespace PocketApp\DbBackup;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use PocketApp\DbBackup\Commands\BackupDatabaseCommand;

class DbBackupServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../config/db-backup.php', 'db-backup');

        $this->app->singleton(BackupRunner::class, function ($app) {
            return new BackupRunner($app['config']->get('db-backup'));
        });
    }

    public function boot()
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/db-backup.php' => config_path('db-backup.php'),
        ], 'db-backup-config');

        $this->commands([BackupDatabaseCommand::class]);

        // Same as callAfterResolving(), written out so it works on every version.
        $schedule = function (Schedule $schedule) {
            $this->schedule($schedule);
        };

        $this->app->afterResolving(Schedule::class, $schedule);

        if ($this->app->resolved(Schedule::class)) {
            $schedule($this->app->make(Schedule::class));
        }
    }

    protected function schedule(Schedule $schedule)
    {
        $config = $this->app['config'];

        if (! $config->get('db-backup.enabled') || ! $config->get('db-backup.schedule.enabled')) {
            return;
        }

        $event = $schedule->command('db-backup:run')
            ->cron($config->get('db-backup.schedule.cron', '0 2 * * *'))
            ->withoutOverlapping(180);

        if ($timezone = $config->get('db-backup.schedule.timezone')) {
            $event->timezone($timezone);
        }

        if ($config->get('db-backup.schedule.on_one_server')) {
            $event->onOneServer();
        }
    }
}
