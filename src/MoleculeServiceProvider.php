<?php

namespace GeorgeBuilds\Molecule;

use GeorgeBuilds\Molecule\Components\Molecule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class MoleculeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../config/livewire-molecule.php',
            'livewire-molecule'
        );

        $this->app->scopedIf(MoleculeResolver::class);
        $this->app->scopedIf(ResolutionContext::class, static fn () => new ResolutionContext(
            Auth::user(), Auth::getDefaultDriver(),
        ));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'livewire-molecule');

        Livewire::component('molecule', Molecule::class);
        DeferredViewerProps::register();

        if (! $this->app->routesAreCached()) {
            $middleware = config()->array('livewire-molecule.tickets.middleware', []);
            Route::middleware(['web', ...$middleware])
                ->get('/_molecule/structure/{ticket}', StructureController::class)
                ->where('ticket', '[a-f0-9]{64}')
                ->name('molecule.structure');
            Route::get('/_molecule/assets/{file}', ViewerAssets::class)
                ->whereIn('file', ['molecule-viewer.js', 'molecule-viewer.css'])
                ->name('molecule.asset');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/livewire-molecule.php' => config_path('livewire-molecule.php'),
            ], 'molecule-config');

            $this->publishes([
                __DIR__.'/../resources/views/components/molecule.blade.php' => resource_path('views/vendor/livewire-molecule/components/molecule.blade.php'),
            ], 'molecule-views');

            $this->publishes(ViewerAssets::publishPaths(), 'molecule-assets');
        }
    }
}
