<?php

namespace App\Jobs;

use App\Space\BackupConfigurationFactory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Spatie\Backup\Tasks\Backup\BackupJobFactory;

class CreateBackupJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    protected $data;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($data = [])
    {
        $this->data = $data;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $config = BackupConfigurationFactory::make($this->data);
        $backupJob = BackupJobFactory::createFromConfig($config);
        if (! defined('SIGINT')) {
            $backupJob->disableSignals();
        }

        $option = $this->data['option'] ?? null;

        if ($option === 'only-db') {
            $backupJob->dontBackupFilesystem();
        }

        if ($option === 'only-files') {
            $backupJob->dontBackupDatabases();
        }

        if (! empty($option)) {
            $prefix = str_replace('_', '-', $option).'-';

            $backupJob->setFilename($prefix.date('Y-m-d-H-i-s').'.zip');
        }

        $backupJob->run();
    }
}
