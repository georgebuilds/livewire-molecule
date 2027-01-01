<?php

namespace App\Providers;

use GeorgeBuilds\Molecule\MoleculeFormat;
use GeorgeBuilds\Molecule\MoleculeResolver;
use GeorgeBuilds\Molecule\ResolutionContext;
use GeorgeBuilds\Molecule\ResolvedMolecule;
use GeorgeBuilds\Molecule\Tests\Support\BrowserStructures;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(MoleculeResolver::class, static fn () => new class extends MoleculeResolver
        {
            protected function canAccessReference(string $reference, ResolutionContext $context): bool
            {
                return $reference === 'fixture' && $context->actor !== null && session('viewer-access') === true;
            }

            protected function loadReference(string $reference, ResolutionContext $context): ResolvedMolecule
            {
                return new ResolvedMolecule(BrowserStructures::sdf(), MoleculeFormat::Sdf);
            }
        });
    }

    public function boot(): void
    {
        require_once base_path('tests/BrowserStructures.php');

        Http::preventStrayRequests();
        Http::fake([
            'https://files.rcsb.org/download/4HHB.pdb' => fn () => Http::response(BrowserStructures::pdb('4HHB')),
            'https://files.rcsb.org/download/6VXX.pdb' => fn () => Http::response(BrowserStructures::pdb('6VXX')),
        ]);

        Livewire::addComponent('installed-viewer', viewPath: resource_path('views/installed-viewer.blade.php'));
    }
}
