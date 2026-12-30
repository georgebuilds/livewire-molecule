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

function pdbStructure(string $name = '1CRN'): string
{
    return "HEADER    {$name}\n"
        ."ATOM      1  N   THR A   1      17.047  14.099   3.625  1.00 13.79           N\n"
        ."END\n";
}

function sdfStructure(string $name = 'Ethanol'): string
{
    return $name."\n".<<<'SDF'
          Workbench

          3  2  0  0  0  0            999 V2000
           -1.2000    0.0000    0.0000 C   0  0  0  0  0  0  0  0  0  0  0  0
            0.0000    0.8000    0.0000 C   0  0  0  0  0  0  0  0  0  0  0  0
            1.2000    0.0000    0.0000 O   0  0  0  0  0  0  0  0  0  0  0  0
          1  2  1  0
          2  3  1  0
        M  END
        $$$$
        SDF;
}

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
        'https://files.rcsb.org/download/*' => Http::response(pdbStructure('pdb data')),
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
        'https://files.rcsb.org/download/*' => Http::response(pdbStructure('pdb data')),
    ]);

    Livewire::test(Molecule::class, [
        'pdb' => '1CRN',
        'pubchemCid' => '2244',
        'smiles' => 'CCO',
    ])
        ->assertSet('moleculeData', pdbStructure('pdb data'))
        ->assertSet('moleculeFormat', 'pdb');
});

it('prefers pubchem over smiles and inchi', function () {
    Http::fake([
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/*' => Http::response(sdfStructure('pubchem data')),
    ]);

    Livewire::test(Molecule::class, [
        'pubchemCid' => '2244',
        'smiles' => 'CCO',
        'inchi' => 'InChI=1S/C2H6O/c1-2-3/h3H,2H2,1H3',
    ])
        ->assertSet('moleculeData', sdfStructure('pubchem data'))
        ->assertSet('moleculeFormat', 'sdf');
});

it('converts inchi to sdf through cactus', function () {
    Cache::flush();

    $inchi = 'InChI=1S/C2H6O/c1-2-3/h3H,2H2,1H3';

    Http::fake([
        'https://cactus.nci.nih.gov/chemical/structure/*/sdf' => Http::response(sdfStructure('inchi sdf')),
    ]);

    Livewire::test(Molecule::class, ['inchi' => $inchi])
        ->assertSet('moleculeData', sdfStructure('inchi sdf'))
        ->assertSet('moleculeFormat', 'sdf')
        ->assertSet('error', null);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://cactus.nci.nih.gov/chemical/structure/InChI%3D1S/C2H6O/c1-2-3/h3H%2C2H2%2C1H3/sdf');
});

it('preserves stereochemical slashes and encodes other delimiters for cactus', function (string $smiles, string $encoded) {
    Http::fake([
        'https://cactus.nci.nih.gov/chemical/structure/*/sdf' => Http::response(sdfStructure('smiles sdf')),
    ]);

    Livewire::test(Molecule::class, ['smiles' => $smiles])
        ->assertSet('error', null);

    Http::assertSent(fn (Request $request): bool => $request->url() === "https://cactus.nci.nih.gov/chemical/structure/{$encoded}/sdf");
})->with([
    ['C/C=C/C', 'C/C%3DC/C'],
    ['F/C=C\\F', 'F/C%3DC%5CF'],
    ['C#C.[Na+]', 'C%23C.%5BNa%2B%5D'],
    ['C%12CCCCC%12', 'C%2512CCCCC%2512'],
]);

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
        'https://files.rcsb.org/download/*' => Http::response(pdbStructure('pdb data')),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', pdbStructure('pdb data'));

    Http::assertSentCount(1);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', pdbStructure('pdb data'));

    Http::assertSentCount(1);
});

it('does not cache external lookups when disabled', function () {
    Cache::flush();
    config()->set('livewire-molecule.cache.enabled', false);

    Http::fake([
        'https://files.rcsb.org/download/*' => Http::response(pdbStructure('pdb data')),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', pdbStructure('pdb data'));

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', pdbStructure('pdb data'));

    Http::assertSentCount(2);
});

it('uses a custom cache prefix', function () {
    Cache::flush();
    config()->set('livewire-molecule.cache.enabled', true);
    config()->set('livewire-molecule.cache.prefix', 'custom_molecule_');

    Http::fake([
        'https://files.rcsb.org/download/*' => Http::response(pdbStructure('pdb data')),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', pdbStructure('pdb data'));

    $expectedKey = 'custom_molecule_pdb:'.sha1('1CRN');

    expect(Cache::has($expectedKey))->toBeTrue()
        ->and(Cache::has('molecule_pdb:'.sha1('1CRN')))->toBeFalse();

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', pdbStructure('pdb data'));

    Http::assertSentCount(1);
});

it('expires cached lookups after the configured ttl', function () {
    Cache::flush();
    config()->set('livewire-molecule.cache.enabled', true);
    config()->set('livewire-molecule.cache.ttl', 60);

    Http::fake([
        'https://files.rcsb.org/download/*' => Http::sequence()
            ->push(pdbStructure('pdb v1'))
            ->push(pdbStructure('pdb v2')),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', pdbStructure('pdb v1'));

    $this->travel(59)->seconds();

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', pdbStructure('pdb v1'));

    Http::assertSentCount(1);

    $this->travel(2)->seconds();

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', pdbStructure('pdb v2'));

    Http::assertSentCount(2);

    $this->travelBack();
});

it('handles failed external responses without exposing response details', function (string $prop, string $value, int $code, string $body) {
    Http::fake(fn () => Http::response($body, $code));

    Livewire::test(Molecule::class, [$prop => $value])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Unable to load the molecule structure.')
        ->assertDontSee('upstream response details');

    Http::assertSentCount(1);
})->with([
    'PDB server error' => ['pdb', '1CRN', 500, 'upstream response details'],
    'PDB empty response' => ['pdb', '1CRN', 200, ''],
    'PubChem server error' => ['pubchemCid', '2244', 500, 'upstream response details'],
    'PubChem empty response' => ['pubchemCid', '2244', 200, ''],
    'SMILES empty response' => ['smiles', 'CCO', 200, ''],
    'InChI server error' => ['inchi', 'InChI=1S/C2H6O/c1-2-3/h3H,2H2,1H3', 500, 'upstream response details'],
    'InChI empty response' => ['inchi', 'InChI=1S/C2H6O/c1-2-3/h3H,2H2,1H3', 200, ''],
]);

it('uses the final status of the pubchem fallback', function () {
    Http::fake([
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/2244/SDF?record_type=3d' => Http::response('Not found', 404),
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/2244/SDF' => Http::response('Unavailable', 500),
    ]);

    Livewire::test(Molecule::class, ['pubchemCid' => '2244'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Unable to load the molecule structure.');

    Http::assertSentCount(2);
});

it('reports connection failures and caches them briefly', function () {
    $attempts = 0;
    Http::fake(function () use (&$attempts): void {
        $attempts++;
        throw new ConnectionException('Private connection details');
    });

    $component = Livewire::test(Molecule::class, ['smiles' => 'CCO'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Unable to load the molecule structure.')
        ->assertDontSee('Private connection details');

    $component->call('refresh')->assertSet('moleculeData', null);
    expect($attempts)->toBe(1);

    $this->travel(31)->seconds();
    $component->call('refresh')->assertSet('moleculeData', null);
    expect($attempts)->toBe(2);
    $this->travelBack();
});

it('uses a shorter connection timeout without increasing the configured request timeout', function (int $timeout, int $connectTimeout) {
    config()->set('livewire-molecule.timeout', $timeout);
    Http::fake(function (Request $request, array $options) use ($timeout, $connectTimeout) {
        expect($options['timeout'])->toBe($timeout)
            ->and($options['connect_timeout'])->toBe($connectTimeout);

        return Http::response(sdfStructure());
    });

    Livewire::test(Molecule::class, ['pubchemCid' => '2244'])->assertSet('error', null);
    Http::assertSentCount(1);
})->with([[10, 3], [1, 1]]);

it('briefly caches malformed upstream structures and replaces them after expiry', function () {
    $url = 'https://files.rcsb.org/download/1CRN.pdb';
    $cacheKey = 'molecule_pdb:'.sha1('1CRN');
    Cache::put($cacheKey, '<html>Old outage page</html>', 86400);
    Http::fake([$url => Http::sequence()->push('<html>Maintenance</html>')->push(pdbStructure())]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Unable to load the molecule structure.');

    expect(Cache::get($cacheKey))->toBe('<html>Old outage page</html>');
    $this->travel(29)->seconds();
    Livewire::test(Molecule::class, ['pdb' => '1CRN'])->assertSet('moleculeData', null);
    Http::assertSentCount(1);

    $this->travel(2)->seconds();
    Livewire::test(Molecule::class, ['pdb' => '1CRN'])->assertSet('moleculeData', pdbStructure());
    Http::assertSentCount(2);
    expect(Cache::get($cacheKey))->toBe(pdbStructure());
    $this->travelBack();
});

it('does not positively cache mismatched, incomplete, invalid UTF-8 or oversized structure bodies', function (string $body) {
    Http::fake(fn () => Http::response($body));
    $cacheKey = 'molecule_smiles:'.sha1('CCO');

    Livewire::test(Molecule::class, ['smiles' => 'CCO'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Unable to load the molecule structure.');

    expect(Cache::has($cacheKey))->toBeFalse();
})->with([
    'PDB instead of SDF' => fn () => pdbStructure(),
    'missing molfile terminator' => fn () => str_replace('M  END', '', sdfStructure()),
    'invalid UTF-8' => fn () => sdfStructure()."\xff",
    'oversized' => fn () => sdfStructure().str_repeat(' ', 16 * 1024 * 1024),
]);

it('accepts a V3000 SDF with CRLF line endings', function () {
    $body = <<<'SDF'
        Carbon monoxide
          Workbench

          0  0  0  0  0  0            999 V3000
        M  V30 BEGIN CTAB
        M  V30 COUNTS 2 1 0 0 0
        M  V30 BEGIN ATOM
        M  V30 1 C 0 0 0 0 CHG=-1
        M  V30 2 O 1.128 0 0 0 CHG=1
        M  V30 END ATOM
        M  V30 BEGIN BOND
        M  V30 1 3 1 2
        M  V30 END BOND
        M  V30 END CTAB
        M  END
        $$$$
        SDF;
    $body = str_replace("\n", "\r\n", $body);
    Http::fake(fn () => Http::response($body));

    Livewire::test(Molecule::class, ['smiles' => '[C-]#[O+]'])
        ->assertSet('moleculeData', $body)
        ->assertSet('error', null);
});

it('briefly caches a missing external structure by source', function () {
    Http::fake([
        'https://files.rcsb.org/download/1CRN.pdb' => Http::sequence()->push('', 404)->push(pdbStructure()),
        'https://files.rcsb.org/download/4HHB.pdb' => Http::response(pdbStructure('4HHB')),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])->assertSet('moleculeData', null);
    Livewire::test(Molecule::class, ['pdb' => '1CRN'])->assertSet('moleculeData', null);
    Livewire::test(Molecule::class, ['pdb' => '4HHB'])->assertSet('moleculeData', pdbStructure('4HHB'));
    Http::assertSentCount(2);

    $this->travel(31)->seconds();
    Livewire::test(Molecule::class, ['pdb' => '1CRN'])->assertSet('moleculeData', pdbStructure());
    Http::assertSentCount(3);
    $this->travelBack();
});

it('does not cache external failures when caching is disabled', function () {
    config()->set('livewire-molecule.cache.enabled', false);
    Http::fake(['https://files.rcsb.org/download/1CRN.pdb' => Http::sequence()->push('', 503)->push(pdbStructure())]);

    Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('error', 'Unable to load the molecule structure.')
        ->call('refresh')
        ->assertSet('error', null)
        ->assertSet('moleculeData', pdbStructure());

    Http::assertSentCount(2);
});

it('handles invalid UTF-8 in inline SDF and recovers when its parent supplies valid text', function () {
    Http::fake();

    $component = Livewire::test(Molecule::class, ['sdf' => "Invalid \xff"])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'The supplied SDF must be valid UTF-8 text.');

    SupportReactiveProps::$pendingChildParams[$component->id()] = ['sdf' => sdfStructure()];

    $component->call('$refresh')
        ->assertSet('moleculeData', sdfStructure())
        ->assertSet('error', null);

    SupportReactiveProps::$pendingChildParams[$component->id()] = ['sdf' => "Invalid \xff"];

    $component->call('$refresh')
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'The supplied SDF must be valid UTF-8 text.');

    Http::assertNothingSent();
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
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/2244/SDF?record_type=3d' => Http::response(sdfStructure('pubchem 3d data')),
    ]);

    Livewire::test(Molecule::class, ['pubchemCid' => '2244'])
        ->assertSet('moleculeData', sdfStructure('pubchem 3d data'))
        ->assertSet('moleculeFormat', 'sdf')
        ->assertSet('error', null);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/2244/SDF?record_type=3d');
});

it('falls back to 2d sdf when pubchem has no 3d conformer', function () {
    Cache::flush();

    Http::fake([
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/2244/SDF?record_type=3d' => Http::response('Not found', 404),
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/2244/SDF' => Http::response(sdfStructure('pubchem 2d data')),
    ]);

    Livewire::test(Molecule::class, ['pubchemCid' => '2244'])
        ->assertSet('moleculeData', sdfStructure('pubchem 2d data'))
        ->assertSet('moleculeFormat', 'sdf')
        ->assertSet('error', null);

    Http::assertSentCount(2);
});

it('url encodes pdb and pubchem identifiers', function () {
    Cache::flush();

    Http::fake([
        'https://files.rcsb.org/download/*' => Http::response(pdbStructure('pdb data')),
        'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/*' => Http::response(sdfStructure('pubchem data')),
    ]);

    Livewire::test(Molecule::class, ['pdb' => '1C RN/test'])
        ->assertSet('moleculeData', pdbStructure('pdb data'));

    Livewire::test(Molecule::class, ['pubchemCid' => '22 44/test'])
        ->assertSet('moleculeData', sdfStructure('pubchem data'));

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'download/1C%20RN%2Ftest.pdb'));
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'cid/22%2044%2Ftest/SDF'));
});

it('does not re-fetch molecule data when only display options change', function () {
    Cache::flush();
    config()->set('livewire-molecule.cache.enabled', false);

    Http::fake([
        'https://cactus.nci.nih.gov/chemical/structure/CCO/sdf' => Http::response(sdfStructure('ethanol sdf')),
    ]);

    $component = Livewire::test(Molecule::class, ['smiles' => 'CCO'])
        ->assertSet('moleculeData', sdfStructure('ethanol sdf'));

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
        ->assertSet('moleculeData', sdfStructure('ethanol sdf'));

    Http::assertSentCount(1);
});

it('reacts to parent reactive prop updates and recovers from errors', function () {
    Cache::flush();

    Http::fake([
        'https://cactus.nci.nih.gov/chemical/structure/INVALID/sdf' => Http::response('bad smiles', 500),
        'https://cactus.nci.nih.gov/chemical/structure/CCO/sdf' => Http::response(sdfStructure('ethanol sdf')),
        'https://cactus.nci.nih.gov/chemical/structure/c1ccccc1/sdf' => Http::response(sdfStructure('benzene sdf')),
    ]);

    $component = Livewire::test(Molecule::class, ['smiles' => 'INVALID'])
        ->assertSet('moleculeData', null)
        ->assertSet('error', 'Unable to load the molecule structure.');

    // Parent passes ONLY :smiles — omitted display props safely fall back to defaults
    SupportReactiveProps::$pendingChildParams[$component->id()] = [
        'smiles' => 'CCO',
    ];

    $component->call('$refresh')
        ->assertSet('error', null)
        ->assertSet('moleculeData', sdfStructure('ethanol sdf'))
        ->assertSee('width: 100%; height: 400px;', false);

    SupportReactiveProps::$pendingChildParams[$component->id()] = [
        'smiles' => 'c1ccccc1',
        'mode' => 'rotating',
        'style' => 'ball-and-stick',
    ];

    $component->call('$refresh')
        ->assertSet('error', null)
        ->assertSet('moleculeData', sdfStructure('benzene sdf'))
        ->assertSet('mode', 'rotating')
        ->assertSet('style', 'ball-and-stick');

    Http::assertSentCount(3);
});

it('can manually refresh an approved source and spaces out subsequent resolutions', function () {
    config()->set('livewire-molecule.cache.enabled', false);

    Http::fake([
        'https://files.rcsb.org/download/1CRN.pdb' => Http::sequence()
            ->push(pdbStructure('initial'))
            ->push(pdbStructure('refreshed'))
            ->push(pdbStructure('later')),
    ]);

    $component = Livewire::test(Molecule::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', pdbStructure('initial'))
        ->call('refresh')
        ->assertSet('moleculeData', pdbStructure('refreshed'))
        ->call('resolveMoleculeData')
        ->assertSet('moleculeData', pdbStructure('refreshed'));

    Http::assertSentCount(2);

    $this->travel(3)->seconds();
    $component->call('resolveMoleculeData')->assertSet('moleculeData', pdbStructure('later'));
    Http::assertSentCount(3);
    $this->travelBack();
});

it('keeps lookup behind the server-approved source when component methods run', function () {
    config()->set('livewire-molecule.cache.enabled', false);
    Http::fake(['https://cactus.nci.nih.gov/chemical/structure/*/sdf' => Http::response(sdfStructure())]);

    $component = new Molecule;
    $component->smiles = 'CCO';
    $component->mount();
    $component->smiles = 'CO';

    $component->render();
    $component->refresh();
    $component->resolveMoleculeData();

    expect($component->moleculeData)->toBe(sdfStructure());
    Http::assertSentCount(1);
});

it('keeps protected fetch overrides and subclass hydrate hooks working', function () {
    $componentClass = new class extends Molecule
    {
        public function hydrate(): void {}

        protected function fetchFromPdb(string $pdbId): string
        {
            return pdbStructure($pdbId);
        }
    };

    Http::fake();
    $component = Livewire::test($componentClass::class, ['pdb' => '1CRN'])
        ->assertSet('moleculeData', pdbStructure('1CRN'));

    SupportReactiveProps::$pendingChildParams[$component->id()] = ['pdb' => '4HHB'];

    $component->call('$refresh')->assertSet('moleculeData', pdbStructure('4HHB'));

    Http::assertNothingSent();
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
