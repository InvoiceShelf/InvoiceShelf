<?php

namespace App\Platform\Operations\Installation\Application;

use App\Platform\Operations\Installation\Authentication\InstallWizardAuth;
use App\Platform\Operations\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

class InstallationState
{
    /**
     * The value of the profile_complete setting once the install is done.
     */
    public const COMPLETED = 'COMPLETED';

    /**
     * Check if database is created
     *
     * @return bool
     */
    public static function isDbCreated()
    {
        return self::tableExists('users');
    }

    /**
     * Check if database is created
     *
     * @return bool|int|string
     */
    public static function tableExists($table)
    {
        static $cache = [];

        if (isset($cache[$table])) {
            return $cache[$table];
        }

        try {
            $flag = Schema::hasTable($table);
        } catch (QueryException|\Exception $e) {
            $flag = false;
        }

        $cache[$table] = $flag;

        return $cache[$table];
    }

    /**
     * Set the app version
     *
     * @return void
     */
    public static function setCurrentVersion()
    {
        $version = preg_replace('~[\r\n]+~', '', File::get(base_path('version.md')));
        if (! $version) {
            return;
        }
        Setting::setSetting('version', $version);
    }

    /**
     * Mark the installation finished: the installer closes, and the tokens it
     * handed the setup wizard stop working, since nothing else ever revokes
     * them.
     */
    public static function complete(): void
    {
        Setting::setSetting('profile_complete', self::COMPLETED);
        self::remember();

        Sanctum::$personalAccessTokenModel::query()
            ->where('name', InstallWizardAuth::TOKEN_NAME)
            ->delete();
    }

    /**
     * Note on disk that this installation was finished, for the one moment the
     * database cannot say so: see refuseWhileUnreachable().
     */
    public static function remember(): void
    {
        $marker = self::markerPath();

        if (! File::exists($marker)) {
            rescue(fn () => File::put($marker, now()->toIso8601String()."\n"));
        }
    }

    /**
     * Turn the request away when a finished installation cannot read its
     * database. An unreadable database otherwise looks like one that was never
     * set up, which would reopen the installer to anyone, and its database
     * step points the application at a database of the caller's choosing.
     *
     * A database that answers always has the last word, so emptying it still
     * starts the installer again.
     */
    public static function refuseWhileUnreachable(): void
    {
        abort_if(File::exists(self::markerPath()), 503, 'The database cannot be reached.');
    }

    private static function markerPath(): string
    {
        return (string) config('installer.completed_marker');
    }

    /**
     * Whether the installation has finished, read from the database each time
     * rather than through the per-process table probe above, so a process that
     * started before the schema existed still gets the right answer.
     */
    public static function isComplete(): bool
    {
        try {
            return Setting::getSetting('profile_complete') === self::COMPLETED;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * The same question for a web request, where a wrong "no" would open the
     * installer: when the database cannot be read and the installation is
     * known to have been finished, the request ends in a 503 instead.
     */
    public static function isCompleteOrRefuse(): bool
    {
        try {
            $complete = Schema::hasTable('users')
                && Setting::getSetting('profile_complete') === self::COMPLETED;
        } catch (\Throwable) {
            self::refuseWhileUnreachable();

            return false;
        }

        if ($complete) {
            self::remember();
        }

        return $complete;
    }
}
