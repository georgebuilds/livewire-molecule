<?php

use GeorgeBuilds\Molecule\MoleculeResolver;
use GeorgeBuilds\Molecule\Tests\Support\BrowserPolicy;
use GeorgeBuilds\Molecule\Tests\Support\BrowserResolver;
use GeorgeBuilds\Molecule\Tests\Support\BrowserStructures;
use GeorgeBuilds\Molecule\Tests\Support\Php86Session;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

Php86Session::configure(app(), storage_path('framework/sessions/molecule-workbench.sqlite'));
config()->set('livewire.csp_safe', filter_var(env('MOLECULE_CSP', true), FILTER_VALIDATE_BOOL));

Route::get('/', fn () => view('workbench::sandbox'));

Livewire::addComponent('molecule-rerenders', viewPath: __DIR__.'/../resources/views/molecule-rerenders.blade.php');
Route::get('/rerenders', fn () => view('workbench::rerenders'));

Route::get('/qualification.css', fn () => response(file_get_contents(__DIR__.'/../resources/qualification.css'), 200, ['Content-Type' => 'text/css']));
app('router')->pushMiddlewareToGroup('web', BrowserPolicy::class);

if (class_exists(MoleculeResolver::class)) {
    app()->bind(MoleculeResolver::class, BrowserResolver::class);
}

Http::fake([
    'https://files.rcsb.org/download/*' => function (Request $request) {
        $id = basename(parse_url($request->url(), PHP_URL_PATH), '.pdb');

        return $id === 'BAD' ? Http::response('<html>invalid</html>') : Http::response(BrowserStructures::pdb($id));
    },
]);

Livewire::addComponent('qualification-parent', viewPath: __DIR__.'/../resources/views/qualification-parent.blade.php');
Route::get('/qualification', function () {
    $scenario = request()->query('scenario', 'identifier');

    return view('workbench::qualification', [
        'scenario' => $scenario,
        'count' => min(20, max(1, (int) request()->query('count', 1))),
    ]);
});
