<?php

namespace App\Platform\Storage\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Expense receipts used to be stored on the public disk, where anybody who
 * knows the address can open them, and so were bill attachments where the
 * public disk is the default. New ones go to the private disk; this moves the
 * ones uploaded before that. It can be run again at any time.
 */
class MigrateMediaToPrivateDisk extends Command
{
    protected $signature = 'media:secure {--dry-run : Show what would be moved without moving}';

    protected $description = 'Move expense receipts and bill attachments from the public disk to the private disk';

    /** Expense receipts, and the files attached to bills and supplier credits. */
    private const PRIVATE_COLLECTIONS = ['receipts', 'purchase_documents'];

    private const PUBLIC_DISK = 'public';

    private const PRIVATE_DISK = 'local';

    public function handle(): int
    {
        // Folders made on the private disk are open to their owner alone, so
        // what root moves there the application could not read any more.
        $owner = @fileowner(storage_path('app'));

        if (! $this->option('dry-run') && function_exists('posix_geteuid') && posix_geteuid() === 0 && $owner !== false && $owner !== 0) {
            $name = posix_getpwuid($owner)['name'] ?? '#'.$owner;
            $this->error("Run this as the user the application runs as, not as root: sudo -u {$name} php artisan media:secure");

            return self::FAILURE;
        }

        $receipts = Media::query()
            ->whereIn('collection_name', self::PRIVATE_COLLECTIONS)
            ->where('disk', self::PUBLIC_DISK);

        if ($receipts->doesntExist()) {
            $this->info('No receipts or bill attachments on the public disk.');

            return self::SUCCESS;
        }

        $counts = ['moved' => 0, 'missing' => 0, 'failed' => 0];

        foreach ($receipts->lazyById() as $receipt) {
            $counts[$this->secure($receipt)]++;
        }

        $this->info(sprintf(
            '%s: %d, not found on disk: %d, failed: %d',
            $this->option('dry-run') ? 'Would move' : 'Moved',
            $counts['moved'], $counts['missing'], $counts['failed'],
        ));

        return $counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * The original goes last, once its copy is complete and on record, so that
     * an interruption never costs anybody a receipt.
     */
    private function secure(Media $receipt): string
    {
        $path = $receipt->getPathRelativeToRoot();
        $public = Storage::disk(self::PUBLIC_DISK);
        $private = Storage::disk(self::PRIVATE_DISK);

        if (! $public->exists($path)) {
            $this->warn("Not found: {$path}");

            return 'missing';
        }

        if ($this->option('dry-run')) {
            $this->line("Would move: {$path}");

            return 'moved';
        }

        try {
            $copied = $private->writeStream($path, $public->readStream($path))
                && $private->size($path) === $public->size($path);
        } catch (\Throwable $e) {
            report($e);
            $copied = false;
        }

        if (! $copied) {
            $this->error("Could not copy: {$path}");

            return 'failed';
        }

        $receipt->forceFill(['disk' => self::PRIVATE_DISK, 'conversions_disk' => self::PRIVATE_DISK])->save();

        $public->delete($path);

        if ($public->allFiles(dirname($path)) === []) {
            $public->deleteDirectory(dirname($path));
        }

        return 'moved';
    }
}
