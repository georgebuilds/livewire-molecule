<?php

use GeorgeBuilds\Molecule\Components\Molecule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Livewire\Features\SupportReactiveProps\SupportReactiveProps;
use Livewire\Livewire;

it('renders without errors', function () {
    Livewire::test(Molecule::class)
        ->assertStatus(200);
});

it('shows error when no molecule identifier provided', function () {
    Livewire::test(Molecule::class)
        ->assertSet('error', 'No molecule identifier provided. Use smiles, inchi, pdb, sdf, or pubchem-cid.');
});

it('accepts sdf data directly', function () {
    $sdfData = 'mock sdf content';

    Livewire::test(Molecule::class, ['sdf' => $sdfData])
        ->assertSet('moleculeData', $sdfData)
        ->assertSet('moleculeFormat', 'sdf')
        ->assertSet('error', null);
});

it('prefers sdf over other identifiers', function () {
    Http::fake([
        'https://files.rcsb.org/download/*' => Http::response('pdb data'),
    ]);

    Livewire::test(Molecule::class, [
        'sdf' => 'primary sdf',
        'pdb' => '1CRN',
        'smiles' => 'CCO',
    ])
        ->assertSet('moleculeData', 'primary sdf')
        ->assertSet('moleculeFormat', 'sdf');

    Http::assertNothingSent();
});

it('prefers pdb over pubchem and conversions', function () {
    Http::fake([
        'https://files.rcsb.org/download/*' => Http::response('pdb data'),
    ]);

    Livewire::test(Molecule::class, [
        'pdb' => '1CRN',
        'pubchemCid' => '2244',
        'smiles' => 'CCO',
    ])
        ->assertSet('moleculeData', 'pdb data')
        ->assertSet('moleculeFormat', 'pdb');
});

it('prefers pubchem over smiles and inchi', function () {
    Http::fake([
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/*' => Http::response('pubchem data'),
    ]);

    Livewire::test(Molecule::class, [
        'pubchemCid' => '2244',
        'smiles' => 'CCO',
        'inchi' => 'InChI=1S/C2H6O/c1-2-3/h3H,2H2,1H3',
    ])
        ->assertSet('moleculeData', 'pubchem data')
        ->assertSet('moleculeFormat', 'sdf');
});

it('converts inchi to sdf through cactus', function () {
    Cache::flush();

    $inchi = 'InChI=1S/C2H6O/c1-2-3/h3H,2H2,1H3';

    Http::fake([
        'https://cactus.nci.nih.gov/chemical/structure/*/sdf' => Http::response('inchi sdf'),
    ]);

    Livewire::test(Molecule::class, ['inchi' => $inchi])
        ->assertSet('moleculeData', 'inchi sdf')
        ->assertSet('moleculeFormat', 'sdf')
        ->assertSet('error', null);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), rawurlencode($inchi)));
});

it('sets default mode to interactive', function () {
    Livewire::test(Molecule::class)
        ->assertSet('mode', 'interactive');
});

it('accepts custom display options', function () {
    Livewire::test(Molecule::class, [
        'sdf' => 'mock data',
        'mode' => 'rotating',
        'style' => 'sphere',
        'backgroundColor' => '#000000',
    ])
        ->assertSet('mode', 'rotating')
        ->assertSet('style', 'sphere')
        ->assertSet('backgroundColor', '#000000');
});

it('uses default background color from config', function () {
    config()->set('livewire-molecule.default_background', '#123456');

    Livewire::test(Molecule::class, [
        'sdf' => 'mock data',
    ])
        ->assertSet('backgroundColor', '#123456');
});

it('merges viewer options with config defaults', function () {
    config()->set('livewire-molecule.viewer_options', [
        'disableFog' => true,
        'backgroundAlpha' => 0.5,
    ]);

    Livewire::test(Molecule::class, [
        'sdf' => 'mock data',
        'viewerOptions' => ['backgroundAlpha' => 0.2],
    ])
        ->assertSet('viewerOptions', [
            'disableFog' => true,
            'backgroundAlpha' => 0.2,
        ]);
});

it('merges model options with config defaults', function () {
    config()->set('livewire-molecule.model_options', [
        'keepH' => true,
        'doAssembly' => false,
    ]);

    Livewire::test(Molecule::class, [
        'sdf' => 'mock data',
        'modelOptions' => ['keepH' => false],
    ])
        ->assertSet('modelOptions', [
            'keepH' => false,
            'doAssembly' => false,
        ]);
});

it('merges style options with config defaults', function () {
    config()->set('livewire-molecule.style_options', [
        'stick' => ['radius' => 0.2],
    ]);

    Livewire::test(Molecule::class, [
        'sdf' => 'mock data',
        'styleOptions' => ['sphere' => ['scale' => 0.5]],
    ])
        ->assertSet('styleOptions', [
            'stick' => ['radius' => 0.2],
            'sphere' => ['scale' => 0.5],
        ]);
});

it('accepts model and style options', function () {
    Livewire::test(Molecule::class, [
        'sdf' => 'mock data',
        'modelOptions' => ['keepH' => true],
        'styleOptions' => ['stick' => ['radius' => 0.2]],
    ])
        ->assertSet('modelOptions', ['keepH' => true])
        ->assertSet('styleOptions', ['stick' => ['radius' => 0.2]]);
});

it('caches external lookups when enabled', function () {
    Cache::flush();
    config()->set('livewire-molecule.cache.enabled', true);

    Http::fake([
        'https://files.rcsb.org/download/*' => Http::response('pdb data'),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', 'pdb data');

    Http::assertSentCount(1);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', 'pdb data');

    Http::assertSentCount(1);
});

it('does not cache external lookups when disabled', function () {
    Cache::flush();
    config()->set('livewire-molecule.cache.enabled', false);

    Http::fake([
        'https://files.rcsb.org/download/*' => Http::response('pdb data'),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', 'pdb data');

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', 'pdb data');

    Http::assertSentCount(2);
});

it('uses a custom cache prefix', function () {
    Cache::flush();
    config()->set('livewire-molecule.cache.enabled', true);
    config()->set('livewire-molecule.cache.prefix', 'custom_molecule_');

    Http::fake([
        'https://files.rcsb.org/download/*' => Http::response('pdb data'),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', 'pdb data');

    $expectedKey = 'custom_molecule_pdb:'.sha1('1CRN');

    expect(Cache::has($expectedKey))->toBeTrue()
        ->and(Cache::has('molecule_pdb:'.sha1('1CRN')))->toBeFalse();

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', 'pdb data');

    Http::assertSentCount(1);
});

it('expires cached lookups after the configured ttl', function () {
    Cache::flush();
    config()->set('livewire-molecule.cache.enabled', true);
    config()->set('livewire-molecule.cache.ttl', 60);

    Http::fake([
        'https://files.rcsb.org/download/*' => Http::sequence()
            ->push('pdb v1')
            ->push('pdb v2'),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', 'pdb v1');

    $this->travel(59)->seconds();

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', 'pdb v1');

    Http::assertSentCount(1);

    $this->travel(2)->seconds();

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', 'pdb v2');

    Http::assertSentCount(2);

    $this->travelBack();
});

it('surfaces http errors from pdb', function () {
    Http::fake([
        'https://files.rcsb.org/download/*' => Http::response('nope', 500),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Failed to fetch PDB structure: 1CRN (HTTP 500)');
});

it('surfaces empty response errors from pdb', function () {
    Http::fake([
        'https://files.rcsb.org/download/*' => Http::response('', 200),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'PDB API returned empty data for: 1CRN');
});

it('surfaces connection errors from pdb', function () {
    Http::fake(function (): void {
        throw new ConnectionException('connection failed');
    });

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Cannot connect to PDB API. Your server may block outbound HTTP requests. Error: connection failed');
});

it('surfaces empty response errors from pubchem', function () {
    Http::fake([
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/*' => Http::response('', 200),
    ]);

    Livewire::test(Molecule::class, ['pubchemCid' => '2244'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'PubChem API returned empty data for CID: 2244');
});

it('surfaces http errors from pubchem', function () {
    Http::fake([
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/*' => Http::response('nope', 500),
    ]);

    Livewire::test(Molecule::class, ['pubchemCid' => '2244'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Failed to fetch PubChem compound: 2244 (HTTP 500)');
});

it('surfaces http errors from the pubchem 2d fallback', function () {
    Http::fake([
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/2244/SDF?record_type=3d' => Http::response('Not found', 404),
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/2244/SDF' => Http::response('nope', 500),
    ]);

    Livewire::test(Molecule::class, ['pubchemCid' => '2244'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Failed to fetch PubChem compound: 2244 (HTTP 500)');
});

it('surfaces connection errors from pubchem', function () {
    Http::fake(function (): void {
        throw new ConnectionException('connection failed');
    });

    Livewire::test(Molecule::class, ['pubchemCid' => '2244'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Cannot connect to PubChem API. Your server may block outbound HTTP requests. Error: connection failed');
});

it('surfaces empty response errors from cactus for smiles', function () {
    Http::fake([
        'https://cactus.nci.nih.gov/chemical/structure/*/sdf' => Http::response('', 200),
    ]);

    Livewire::test(Molecule::class, ['smiles' => 'CCO'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'NCI CACTUS API returned empty data for SMILES: CCO');
});

it('surfaces http errors from cactus for inchi', function () {
    $inchi = 'InChI=1S/C2H6O/c1-2-3/h3H,2H2,1H3';

    Http::fake([
        'https://cactus.nci.nih.gov/chemical/structure/*/sdf' => Http::response('nope', 500),
    ]);

    Livewire::test(Molecule::class, ['inchi' => $inchi])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Failed to convert InChI to 3D structure (HTTP 500). The InChI string may be invalid.');
});

it('surfaces empty response errors from cactus for inchi', function () {
    $inchi = 'InChI=1S/C2H6O/c1-2-3/h3H,2H2,1H3';

    Http::fake([
        'https://cactus.nci.nih.gov/chemical/structure/*/sdf' => Http::response('', 200),
    ]);

    Livewire::test(Molecule::class, ['inchi' => $inchi])
        ->assertSet('moleculeData', null)
        ->assertSet('error', "NCI CACTUS API returned empty data for InChI: {$inchi}");
});

it('surfaces connection errors from cactus', function () {
    Http::fake(function (): void {
        throw new ConnectionException('connection failed');
    });

    Livewire::test(Molecule::class, ['smiles' => 'CCO'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Cannot connect to NCI CACTUS API. Your server may block outbound HTTP requests. Error: connection failed');
});

it('surfaces connection errors from cactus for inchi', function () {
    Http::fake(function (): void {
        throw new ConnectionException('connection failed');
    });

    Livewire::test(Molecule::class, ['inchi' => 'InChI=1S/C2H6O/c1-2-3/h3H,2H2,1H3'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Cannot connect to NCI CACTUS API. Your server may block outbound HTTP requests. Error: connection failed');
});

it('accepts rotating mode', function () {
    Livewire::test(Molecule::class, [
        'sdf' => 'mock data',
        'mode' => 'rotating',
    ])
        ->assertSet('mode', 'rotating');
});

it('accepts static mode', function () {
    Livewire::test(Molecule::class, [
        'sdf' => 'mock data',
        'mode' => 'static',
    ])
        ->assertSet('mode', 'static');
});

it('renders interactive mode by default', function () {
    Livewire::test(Molecule::class, [
        'sdf' => 'mock data',
    ])
        ->assertSet('mode', 'interactive');
});

it('requests 3d coordinates from pubchem by default', function () {
    Cache::flush();

    Http::fake([
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/2244/SDF?record_type=3d' => Http::response('pubchem 3d data'),
    ]);

    Livewire::test(Molecule::class, ['pubchemCid' => '2244'])
        ->assertSet('moleculeData', 'pubchem 3d data')
        ->assertSet('moleculeFormat', 'sdf')
        ->assertSet('error', null);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/2244/SDF?record_type=3d');
});

it('falls back to 2d sdf when pubchem has no 3d conformer', function () {
    Cache::flush();

    Http::fake([
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/2244/SDF?record_type=3d' => Http::response('Not found', 404),
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/2244/SDF' => Http::response('pubchem 2d data'),
    ]);

    Livewire::test(Molecule::class, ['pubchemCid' => '2244'])
        ->assertSet('moleculeData', 'pubchem 2d data')
        ->assertSet('moleculeFormat', 'sdf')
        ->assertSet('error', null);

    Http::assertSentCount(2);
});

it('url encodes pdb and pubchem identifiers', function () {
    Cache::flush();

    Http::fake([
        'https://files.rcsb.org/download/*' => Http::response('pdb data'),
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/*' => Http::response('pubchem data'),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1C RN/test'])
        ->assertSet('moleculeData', 'pdb data');

    Livewire::test(Molecule::class, ['pubchemCid' => '22 44/test'])
        ->assertSet('moleculeData', 'pubchem data');

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'download/1C%20RN%2Ftest.pdb'));
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'cid/22%2044%2Ftest/SDF'));
});

it('does not re-fetch molecule data when only display options change', function () {
    Cache::flush();
    config()->set('livewire-molecule.cache.enabled', false);

    Http::fake([
        'https://cactus.nci.nih.gov/chemical/structure/CCO/sdf' => Http::response('ethanol sdf'),
    ]);

    $component = Livewire::test(Molecule::class, ['smiles' => 'CCO'])
        ->assertSet('moleculeData', 'ethanol sdf');

    SupportReactiveProps::$pendingChildParams[$component->id()] = [
        'smiles' => 'CCO',
        'mode' => 'rotating',
        'style' => 'sphere',
        'width' => '100%',
        'height' => '400px',
    ];

    $component->call('$refresh')
        ->assertSet('mode', 'rotating')
        ->assertSet('style', 'sphere')
        ->assertSet('moleculeData', 'ethanol sdf');

    Http::assertSentCount(1);
});

it('reacts to parent reactive prop updates and recovers from errors', function () {
    Cache::flush();

    Http::fake([
        'https://cactus.nci.nih.gov/chemical/structure/INVALID/sdf' => Http::response('bad smiles', 500),
        'https://cactus.nci.nih.gov/chemical/structure/CCO/sdf' => Http::response('ethanol sdf'),
        'https://cactus.nci.nih.gov/chemical/structure/c1ccccc1/sdf' => Http::response('benzene sdf'),
    ]);

    $component = Livewire::test(Molecule::class, ['smiles' => 'INVALID'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Failed to convert SMILES to 3D structure (HTTP 500). The SMILES string may be invalid.');

    // Parent passes ONLY :smiles — omitted display props safely fall back to defaults
    SupportReactiveProps::$pendingChildParams[$component->id()] = [
        'smiles' => 'CCO',
    ];

    $component->call('$refresh')
        ->assertSet('error', null)
        ->assertSet('moleculeData', 'ethanol sdf')
        ->assertSee('width: 100%; height: 400px;', false);

    SupportReactiveProps::$pendingChildParams[$component->id()] = [
        'smiles' => 'c1ccccc1',
        'mode' => 'rotating',
        'style' => 'ball-and-stick',
    ];

    $component->call('$refresh')
        ->assertSet('error', null)
        ->assertSet('moleculeData', 'benzene sdf')
        ->assertSet('mode', 'rotating')
        ->assertSet('style', 'ball-and-stick');

    Http::assertSentCount(3);
});

it('can manually re-resolve molecule data via refresh action', function () {
    Cache::flush();
    config()->set('livewire-molecule.cache.enabled', false);

    Http::fake([
        'https://files.rcsb.org/download/1CRN.pdb' => Http::sequence()
            ->push('pdb v1')
            ->push('pdb v2'),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', 'pdb v1')
        ->call('refresh')
        ->assertSet('moleculeData', 'pdb v2');

    Http::assertSentCount(2);
});

it('uses the configured 3dmol script url', function () {
    Livewire::flushState();

    Route::get('/test-molecule-assets', fn () => Blade::render(
        '<html><head>@livewireStyles</head><body><livewire:molecule sdf="mock data" />@livewireScripts</body></html>'
    ));

    Livewire::test(Molecule::class, ['sdf' => 'mock data'])
        ->assertDontSee('x-init="init()"', false)
        ->assertSee('wire:ignore', false);

    Livewire::flushState();
    config()->set('livewire-molecule.script_url', 'https://cdn.example.com/3Dmol-min.js');
    $this->get('/test-molecule-assets')
        ->assertOk()
        ->assertSee('https://cdn.example.com/3Dmol-min.js', false);
});

it('pins the default 3dmol script to a versioned asset', function () {
    Livewire::flushState();

    Route::get('/test-molecule-default-asset', fn () => Blade::render(
        '<html><head>@livewireStyles</head><body><livewire:molecule sdf="mock data" />@livewireScripts</body></html>'
    ));

    $this->get('/test-molecule-default-asset')
        ->assertOk()
        ->assertSee('https://cdn.jsdelivr.net/npm/3dmol@3.0.0/build/3Dmol-min.js', false)
        ->assertDontSee('integrity=', false);
});

it('renders the configured 3dmol script integrity attribute', function () {
    Livewire::flushState();

    Route::get('/test-molecule-integrity', fn () => Blade::render(
        '<html><head>@livewireStyles</head><body><livewire:molecule sdf="mock data" />@livewireScripts</body></html>'
    ));

    config()->set('livewire-molecule.script_integrity', 'sha384-test-integrity');

    $this->get('/test-molecule-integrity')
        ->assertOk()
        ->assertSee('integrity="sha384-test-integrity"', false)
        ->assertSee('crossorigin="anonymous"', false);
});

it('omits the 3dmol script tag when script_url is null', function () {
    Livewire::flushState();

    Route::get('/test-molecule-no-script', fn () => Blade::render(
        '<html><head>@livewireStyles</head><body><livewire:molecule sdf="mock data" />@livewireScripts</body></html>'
    ));

    config()->set('livewire-molecule.script_url', null);
    $this->get('/test-molecule-no-script')
        ->assertOk()
        ->assertDontSee('3Dmol-min.js', false);
});
