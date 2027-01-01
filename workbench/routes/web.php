<?php

use GeorgeBuilds\Molecule\MoleculeResolver;
use GeorgeBuilds\Molecule\Tests\Support\BrowserPolicy;
use GeorgeBuilds\Molecule\Tests\Support\BrowserResolver;
use GeorgeBuilds\Molecule\Tests\Support\BrowserStructures;
use GeorgeBuilds\Molecule\Tests\Support\Php86Session;
use GeorgeBuilds\Molecule\ViewerAssets;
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
Route::get('/qualification-3dmol.js', function () {
    $file = env('MOLECULE_VENDOR_FIXTURE', __DIR__.'/../../node_modules/3dmol/build/3Dmol-min.js');
    abort_unless(is_file($file), 404);

    return response(file_get_contents($file), 200, ['Content-Type' => 'application/javascript']);
});
app('router')->pushMiddlewareToGroup('web', BrowserPolicy::class);

if (class_exists(MoleculeResolver::class)) {
    app()->bind(MoleculeResolver::class, BrowserResolver::class);
}

$lookup = function (Request $request) {
    $id = basename(parse_url($request->url(), PHP_URL_PATH), '.pdb');
    $barrier = env('MOLECULE_LOOKUP_BARRIER');
    if (is_string($barrier)) {
        file_put_contents($barrier.'/lookups', $id.PHP_EOL, FILE_APPEND | LOCK_EX);
        if ($id === 'SLOW') {
            $deadline = microtime(true) + 10;
            while (! is_file($barrier.'/release') && microtime(true) < $deadline) {
                usleep(20_000);
            }
        }
    }

    return $id === 'BAD' ? Http::response('<html>invalid</html>') : Http::response(BrowserStructures::pdb($id));
};
Http::fake(array_fill_keys(array_map(
    fn (string $id) => "https://files.rcsb.org/download/{$id}.pdb",
    ['4HHB', '6VXX', 'BAD', 'SLOW'],
), $lookup));

Livewire::addComponent('qualification-parent', viewPath: __DIR__.'/../resources/views/qualification-parent.blade.php');
Route::get('/qualification', function () {
    $scenario = request()->query('scenario', 'identifier');
    $vendor = request()->query('vendor');

    if ($vendor === 'pinned-sri') {
        config()->set('livewire-molecule.script_integrity', ViewerAssets::DEFAULT_INTEGRITY);
    } elseif (in_array($vendor, ['mirror', 'wrong-sri', 'bundled'], true)) {
        config()->set('livewire-molecule.script_url', $vendor === 'bundled' ? null : '/qualification-3dmol.js');
        config()->set('livewire-molecule.script_integrity', $vendor === 'wrong-sri'
            ? 'sha384-'.base64_encode(str_repeat("\0", 48))
            : ViewerAssets::DEFAULT_INTEGRITY);
    }

    return view('workbench::qualification', [
        'scenario' => $scenario,
        'count' => min(20, max(1, (int) request()->query('count', 1))),
        'vendor' => $vendor,
    ]);
});
