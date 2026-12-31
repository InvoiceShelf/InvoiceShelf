<?php

namespace App\Platform\Modules;

use App\Platform\Modules\Console\InstallModuleCommand;
use App\Platform\Modules\Console\ReconcileModulesCommand;
use App\Platform\Modules\Console\SyncModuleAbilitiesCommand;
use App\Platform\Modules\Console\UninstallModuleCommand;
use App\Platform\Modules\Contracts\ModuleSettingsStore;
use App\Platform\Modules\Events\ModuleEnabledEvent;
use App\Platform\Modules\Events\ModuleUninstalledEvent;
use App\Platform\Modules\Infrastructure\BouncerModuleAuthorization;
use App\Platform\Modules\Infrastructure\EloquentCompanyDataReader;
use App\Platform\Modules\Infrastructure\EloquentDocumentReader;
use App\Platform\Modules\Infrastructure\EloquentFinancialDataReader;
use App\Platform\Modules\Infrastructure\EloquentHostSettingsStore;
use App\Platform\Modules\Infrastructure\EloquentInvoiceDocumentReader;
use App\Platform\Modules\Infrastructure\EloquentModuleSettingsStore;
use App\Platform\Modules\Infrastructure\GotenbergPdfCapabilities;
use App\Platform\Modules\Infrastructure\HostDocumentDelivery;
use App\Platform\Modules\Infrastructure\HostDocumentWriter;
use App\Platform\Modules\Infrastructure\HostQrCodeGenerator;
use App\Platform\Modules\Infrastructure\ModuleAssetUrlResolver;
use App\Platform\Modules\Listeners\SyncModuleAbilities;
use App\Platform\Modules\Policies\ModulePolicy;
use App\Platform\Modules\Runtime\ModuleRuntimeAutoloader;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use InvoiceShelf\Modules\Contracts\Host\AssetUrlResolver;
use InvoiceShelf\Modules\Contracts\Host\CompanyDataReader;
use InvoiceShelf\Modules\Contracts\Host\DocumentDelivery;
use InvoiceShelf\Modules\Contracts\Host\DocumentReader;
use InvoiceShelf\Modules\Contracts\Host\DocumentWriter;
use InvoiceShelf\Modules\Contracts\Host\FinancialDataReader;
use InvoiceShelf\Modules\Contracts\Host\InvoiceDocumentReader;
use InvoiceShelf\Modules\Contracts\Host\ModuleAuthorization;
use InvoiceShelf\Modules\Contracts\Host\PdfCapabilities;
use InvoiceShelf\Modules\Contracts\Host\QrCodeGenerator;
use InvoiceShelf\Modules\Contracts\Host\SettingsStore;

class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ModuleSettingsStore::class, EloquentModuleSettingsStore::class);
        $this->app->bind(SettingsStore::class, EloquentHostSettingsStore::class);
        $this->app->bind(ModuleAuthorization::class, BouncerModuleAuthorization::class);
        $this->app->bind(CompanyDataReader::class, EloquentCompanyDataReader::class);
        // These bindings are guarded so a host can boot while upgrading from
        // an older SDK package. The bindings become active as soon as the
        // published SDK containing the contracts is installed.
        if (interface_exists(DocumentReader::class)) {
            $this->app->bind(DocumentReader::class, EloquentDocumentReader::class);
            $this->app->bind(DocumentWriter::class, HostDocumentWriter::class);
            $this->app->bind(DocumentDelivery::class, HostDocumentDelivery::class);
            $this->app->bind(FinancialDataReader::class, EloquentFinancialDataReader::class);
            $this->app->bind(AssetUrlResolver::class, ModuleAssetUrlResolver::class);
        }
        $this->app->bind(InvoiceDocumentReader::class, EloquentInvoiceDocumentReader::class);
        $this->app->bind(PdfCapabilities::class, GotenbergPdfCapabilities::class);
        $this->app->bind(QrCodeGenerator::class, HostQrCodeGenerator::class);

        // nwidart fires modules.{name}.register only for enabled modules, after
        // their providers are registered and before they boot: the point where
        // a bundled module's Composer `files` entries may run. Listening here,
        // in register(), puts the listener in place before nwidart's boot
        // registers the modules.
        Event::listen('modules.*.register', function (string $event, array $payload): void {
            $module = $payload[0] ?? null;
            if (is_object($module) && method_exists($module, 'getName')) {
                ModuleRuntimeAutoloader::loadBundleFiles($module->getName());
            }
        });
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallModuleCommand::class,
                ReconcileModulesCommand::class,
                SyncModuleAbilitiesCommand::class,
                UninstallModuleCommand::class,
            ]);
        }

        // A module's abilities are Bouncer rows, so they have to be written
        // when the module is switched on and cleared when it is removed.
        Event::listen(ModuleEnabledEvent::class, [SyncModuleAbilities::class, 'handleEnabled']);
        Event::listen(ModuleUninstalledEvent::class, [SyncModuleAbilities::class, 'handleUninstalled']);

        Gate::define('manage modules', [ModulePolicy::class, 'manageModules']);
        Gate::define('manage module settings', [ModulePolicy::class, 'manageSettings']);

        $this->app->booted(fn () => $this->dropMissingModuleViewPaths());
    }

    /**
     * Forget the view directories modules register but do not ship.
     *
     * A module's service provider registers `resources/views` whether or not
     * the module has any, and `view:cache` fails on a directory that does not
     * exist. The Docker image runs `optimize` on every start, so one installed
     * module without views stopped the container from starting.
     */
    public function dropMissingModuleViewPaths(): void
    {
        $modules = rtrim((string) config('modules.paths.modules'), '/').'/';
        $finder = View::getFinder();

        foreach ($finder->getHints() as $namespace => $paths) {
            $kept = array_values(array_filter(
                $paths,
                fn (string $path): bool => ! str_starts_with($path, $modules) || is_dir($path),
            ));

            if ($kept !== array_values($paths)) {
                $finder->replaceNamespace($namespace, $kept);
            }
        }
    }
}
