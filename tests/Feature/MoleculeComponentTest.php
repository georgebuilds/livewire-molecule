<?php

use GeorgeBuilds\Molecule\Components\Molecule;
use GeorgeBuilds\Molecule\MoleculeException;
use GeorgeBuilds\Molecule\MoleculeFormat;
use GeorgeBuilds\Molecule\MoleculeResolver;
use GeorgeBuilds\Molecule\MoleculeSource;
use GeorgeBuilds\Molecule\ResolutionContext;
use GeorgeBuilds\Molecule\ResolvedMolecule;
use GeorgeBuilds\Molecule\StructureController;
use GeorgeBuilds\Molecule\StructureTickets;
use GeorgeBuilds\Molecule\Tests\Support\BrowserStructures;
use GeorgeBuilds\Molecule\ViewerAssets;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as UpstreamRequest;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Livewire\Features\SupportReactiveProps\CannotMutateReactivePropException;
use Livewire\Livewire;

class FixtureResolver extends MoleculeResolver
{
    public bool $allowed = true;

    public int $loads = 0;

    protected function canAccessReference(string $reference, ResolutionContext $context): bool
    {
        return $this->allowed && $context->scope === 'lab' && in_array($reference, ['ref-sdf', 'ref-pdb'], true);
    }

    protected function loadReference(string $reference, ResolutionContext $context): ResolvedMolecule
    {
        $this->loads++;

        return $reference === 'ref-sdf'
            ? new ResolvedMolecule(BrowserStructures::sdf(), MoleculeFormat::Sdf)
            : new ResolvedMolecule(BrowserStructures::pdb('4HHB'), MoleculeFormat::Pdb);
    }

    protected function fetchFromPdb(string $pdbId): string
    {
        return BrowserStructures::pdb($pdbId);
    }
}

function viewerRequest(?Store $session = null): Request
{
    if ($session === null) {
        $handler = config('session.driver') === 'compatibility-sqlite'
            ? Session::driver()->getHandler()
            : new ArraySessionHandler(120);
        $session = new Store('molecule-test', $handler);
    }
    $session->start();
    $request = Request::create('http://localhost/_molecule/structure');
    $request->setLaravelSession($session);

    return $request;
}

beforeEach(function () {
    config()->set('cache.serializable_classes', false);
    config()->set('cache.stores.molecule-test', [
        'driver' => 'file',
        'path' => sys_get_temp_dir().'/molecule-test-'.Str::random(12),
    ]);
    config()->set('livewire-molecule.tickets.store', 'molecule-test');
    Http::preventStrayRequests();
});

afterEach(function () {
    File::deleteDirectory(config('cache.stores.molecule-test.path'));
});

it('renders an empty viewer without any upstream requests', function () {
    Http::fake();
    Livewire::test(Molecule::class)->assertStatus(200)->assertSet('descriptor.mode', 'empty');
    Http::assertNothingSent();
});

it('uses the validated raw snapshot in preference to legacy identifiers', function () {
    $sdf = BrowserStructures::sdf();
    Http::fake();

    $component = Livewire::test(Molecule::class, ['sdf' => $sdf, 'pdb' => '4HHB', 'smiles' => 'CCO'])
        ->assertSet('descriptor.mode', 'raw')
        ->assertSet('sdf', $sdf);
    expect($component->snapshot['data'] ?? $component->instance()->getPublicPropertiesDefinedBySubClass())
        ->not->toHaveKey('moleculeData');
    expect(substr_count($component->html(), 'MOLECULE-TEST-Ethanol'))->toBe(1);
    Http::assertNothingSent();
});

it('rejects malformed raw structures and exclusive source conflicts', function () {
    Livewire::test(Molecule::class, ['sdf' => '<html>oops</html>'])->assertSet('descriptor.error', 'invalid-format');
    Livewire::test(Molecule::class, ['structureRef' => 'ref-sdf', 'pdb' => '4HHB'])->assertSet('descriptor.error', 'source-conflict');
});

it('sanitizes invalid UTF-8 in raw state before the snapshot is serialized', function () {
    Livewire::test(Molecule::class, ['sdf' => "\xff"])
        ->assertSet('descriptor.error', 'invalid-format')
        ->assertSet('sdf', "\0");
});

it('renders a ticket for the first legacy identifier without resolving in mount', function () {
    Route::middleware('web')->get('/viewer', fn () => Blade::render('<livewire:molecule pdb="4HHB" pubchem-cid="2244" smiles="CCO" inchi="InChI=1S/C" />'));
    Http::fake(['https://files.rcsb.org/download/4HHB.pdb' => Http::response(BrowserStructures::pdb('4HHB'))]);

    $page = $this->get('/viewer')->assertOk()->assertDontSee('MOLECULE-TEST');
    Http::assertNothingSent();
    preg_match('~/_molecule/structure/[a-f0-9]{64}~', str_replace('\\/', '/', $page->getContent()), $matches);
    expect($matches)->not->toBeEmpty();
    foreach ($page->headers->getCookies() as $cookie) {
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
    }
    $this->get($matches[0])->assertOk()
        ->assertHeader('X-Molecule-Format', 'pdb')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin')
        ->assertContent(BrowserStructures::pdb('4HHB'));
    Http::assertSentCount(1);
});

it('keeps the raw generation for style, unused sources and generic refresh', function () {
    $viewer = Livewire::test(Molecule::class, ['sdf' => BrowserStructures::sdf(), 'smiles' => 'CCO']);
    $viewer->call('$refresh')->assertSet('descriptor.generation', 1);
    $component = $viewer->instance();
    $component->smiles = 'C';
    $component->style = 'sphere';
    $component->hydrateDescriptor();
    expect($component->descriptor['generation'])->toBe(1);

    $component->sdf = BrowserStructures::sdf(large: true);
    $component->hydrateDescriptor();
    expect($component->descriptor['generation'])->toBe(2);
});

it('guards refresh against a pending browser source edit', function () {
    Http::fake();
    $viewer = Livewire::test(Molecule::class, ['pdb' => '4HHB']);
    $component = $viewer->instance();
    $before = $component->descriptor;
    $component->pdb = '6VXX';
    $component->refresh();
    expect($component->descriptor)->toBe($before);
    expect(fn () => $viewer->set('pdb', '6VXX'))->toThrow(CannotMutateReactivePropException::class);
    Http::assertNothingSent();
});

it('leaves the active grant intact when an incoming update bundles a source edit with refresh', function () {
    Route::middleware('web')->get('/viewer', fn () => Blade::render('<livewire:molecule pdb="4HHB" />'));
    Http::fake(['https://files.rcsb.org/download/4HHB.pdb' => Http::response(BrowserStructures::pdb('4HHB'))]);
    $page = $this->get('/viewer')->assertOk();
    foreach ($page->headers->getCookies() as $cookie) {
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
    }
    preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    $snapshot = html_entity_decode($matches[1], ENT_QUOTES);

    $this->postJson(Livewire::getUpdateUri(), [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => ['pdb' => '6VXX'],
            'calls' => [['path' => '', 'method' => 'refresh', 'params' => []]],
        ]],
    ], ['X-Livewire' => 'true'])->assertServerError();

    Http::assertNothingSent();
    $url = json_decode($snapshot, true)['data']['descriptor'][0]['url'];
    $this->get($url)->assertOk()->assertContent(BrowserStructures::pdb('4HHB'));
    Http::assertSentCount(1);
});

it('fails with an actionable descriptor on a process-local store', function () {
    config()->set('livewire-molecule.tickets.store', 'array');
    Livewire::test(Molecule::class, ['pdb' => '4HHB'])->assertSet('descriptor.error', 'store-unavailable');
});

it('authorizes the active ticket by generation, session and tenant before resolution', function () {
    $tickets = app(StructureTickets::class);
    $request = viewerRequest();
    $context = new ResolutionContext(scope: 'tenant-a');
    $source = MoleculeSource::pdb('4HHB');
    $instance = Str::random(20);
    $first = $tickets->rotate($request, $context, $instance, 0, $source, false);
    expect($first->expires - time())->toBeBetween(599, 600);
    expect($tickets->read($request, $context, $first->ticket)->source->value)->toBe('4HHB');
    expect(fn () => $tickets->read(viewerRequest(), $context, $first->ticket))->toThrow(MoleculeException::class, 'inaccessible');
    expect(fn () => $tickets->read($request, new ResolutionContext(scope: 'tenant-b'), $first->ticket))->toThrow(MoleculeException::class, 'inaccessible');

    $second = $tickets->rotate($request, $context, $instance, 1, MoleculeSource::pdb('6VXX'), true);
    expect($second->generation)->toBe(2);
    expect(fn () => $tickets->rotate($request, $context, $instance, 1, $source, true))->toThrow(MoleculeException::class, 'reload');
    expect(fn () => $tickets->rotate($request, $context, $instance, 2, $source, true))->toThrow(MoleculeException::class, 'refresh-throttled');
    expect(fn () => $tickets->read($request, $context, $first->ticket))->toThrow(MoleculeException::class, 'inaccessible');
    expect($tickets->read($request, $context, $second->ticket)->source->value)->toBe('6VXX');
});

it('can renew an expired ticket while the current revision remains in cache', function () {
    $tickets = app(StructureTickets::class);
    $request = viewerRequest();
    $context = new ResolutionContext;
    $instance = Str::random(20);
    $source = MoleculeSource::pdb('4HHB');
    $grant = $tickets->rotate($request, $context, $instance, 0, $source, false);

    $this->travel(11)->minutes();
    expect(fn () => $tickets->read($request, $context, $grant->ticket))->toThrow(MoleculeException::class, 'inaccessible');
    expect($tickets->rotate($request, $context, $instance, 1, $source, true)->generation)->toBe(2);
    Cache::store('molecule-test')->forget('molecule:v4:instance:'.$instance);
    expect(fn () => $tickets->rotate($request, $context, $instance, 2, $source, true))->toThrow(MoleculeException::class, 'reload');
});

it('denies reference delivery by default and checks policy on every GET', function (string $reference, string $format) {
    $tickets = app(StructureTickets::class);
    $request = viewerRequest();
    $context = new ResolutionContext(new GenericUser(['id' => 1]), scope: 'lab');
    $this->app->instance(ResolutionContext::class, $context);
    $grant = $tickets->rotate($request, $context, Str::random(20), 0, MoleculeSource::reference($reference), false);
    $controller = app(StructureController::class);

    expect($controller($request, $grant->ticket)->getStatusCode())->toBe(404);
    $resolver = new FixtureResolver;
    $this->app->instance(MoleculeResolver::class, $resolver);

    $response = $controller($request, $grant->ticket);
    expect($response->getStatusCode())->toBe(200);
    expect($response->headers->get('x-molecule-format'))->toBe($format);
    expect($response->headers->get('cache-control'))->toBe('no-store, private');
    expect($controller($request, $grant->ticket)->getStatusCode())->toBe(200);
    expect($resolver->loads)->toBe(2);

    $resolver->allowed = false;
    $rejected = $controller($request, $grant->ticket);
    expect($rejected->getStatusCode())->toBe(404);
    expect($rejected->getContent())->toBe('');
    expect($resolver->loads)->toBe(2);

    $request->headers->set('Sec-Fetch-Site', 'same-site');
    expect($controller($request, $grant->ticket)->getStatusCode())->toBe(404);
})->with([['ref-sdf', 'sdf'], ['ref-pdb', 'pdb']]);

it('retains the source policy when the actor logs out', function () {
    $tickets = app(StructureTickets::class);
    $request = viewerRequest();
    $context = new ResolutionContext(new GenericUser(['id' => 1]));
    $grant = $tickets->rotate($request, $context, Str::random(20), 0, MoleculeSource::pdb('4HHB'), false);
    expect(fn () => $tickets->read($request, new ResolutionContext, $grant->ticket))->toThrow(MoleculeException::class, 'inaccessible');
    $request->session()->regenerate();
    expect(fn () => $tickets->read($request, $context, $grant->ticket))->toThrow(MoleculeException::class, 'inaccessible');
});

it('keeps structure ticket rotation independent of the lookup cache', function () {
    config()->set('livewire-molecule.cache.enabled', false);
    $tickets = app(StructureTickets::class);
    $request = viewerRequest();
    $context = new ResolutionContext;
    $grant = $tickets->rotate($request, $context, Str::random(20), 0, MoleculeSource::pdb('4HHB'), false);
    expect($tickets->read($request, $context, $grant->ticket)->generation)->toBe(1);
});

it('stages deferred props only for their owning session and clears them on mount', function () {
    $tickets = app(StructureTickets::class);
    $request = viewerRequest();
    $instance = Str::random(20);
    $tickets->stageDeferred($request, $instance, ['pdb' => '4HHB'], true);
    $tickets->stageDeferred(viewerRequest(), $instance, ['pdb' => 'FOREIGN'], false);
    expect($tickets->deferred($request, $instance)->props)->toBe(['pdb' => '4HHB']);
    $tickets->stageDeferred($request, $instance, ['pdb' => '6VXX'], false);
    expect($tickets->deferred($request, $instance)->props)->toBe(['pdb' => '6VXX']);
    expect($tickets->deferred(viewerRequest(), $instance))->toBeNull();
    $tickets->rotate($request, new ResolutionContext, $instance, 0, MoleculeSource::pdb('6VXX'), false);
    expect($tickets->deferred($request, $instance))->toBeNull();
});

it('rejects malformed cache records and old object records safely', function () {
    $cache = Cache::store('molecule-test');
    $tickets = app(StructureTickets::class);
    $request = viewerRequest();
    $context = new ResolutionContext;
    $instance = Str::random(20);
    $source = MoleculeSource::pdb('4HHB');
    $grant = $tickets->rotate($request, $context, $instance, 0, $source, false);
    $ticketKey = 'molecule:v4:ticket:'.$grant->ticket;
    $instanceKey = 'molecule:v4:instance:'.$instance;

    $original = $cache->get($ticketKey);
    $cache->put($ticketKey, [...$original, 'source' => ['kind' => 'pdb', 'value' => []]], 600);
    expect(fn () => $tickets->read($request, $context, $grant->ticket))->toThrow(MoleculeException::class, 'inaccessible');
    $cache->put($ticketKey, $grant, 600);
    expect(fn () => $tickets->read($request, $context, $grant->ticket))->toThrow(MoleculeException::class, 'inaccessible');
    $cache->put($ticketKey, $original, 600);

    $revision = $cache->get($instanceKey);
    $cache->put($instanceKey, [...$revision, 'generation' => '1'], 600);
    expect(fn () => $tickets->read($request, $context, $grant->ticket))->toThrow(MoleculeException::class, 'inaccessible');
    expect(fn () => $tickets->rotate($request, $context, $instance, 1, $source, true))->toThrow(MoleculeException::class, 'reload');
    $cache->put($instanceKey.':pending', ['session' => $revision['session'], 'props' => ['pdb' => ['4HHB']]], 600);
    expect($tickets->deferred($request, $instance))->toBeNull();
});

it('uses the application ticket store and package asset routes for null and empty defaults', function (?string $value) {
    config()->set('cache.default', 'molecule-test');
    config()->set('livewire-molecule.tickets.store', $value);
    config()->set('livewire-molecule.assets_path', $value);
    $request = viewerRequest();
    $context = new ResolutionContext;
    $tickets = app(StructureTickets::class);
    $grant = $tickets->rotate($request, $context, Str::random(20), 0, MoleculeSource::pdb('4HHB'), false);
    expect($tickets->read($request, $context, $grant->ticket)->source->value)->toBe('4HHB');
    expect(ViewerAssets::url('molecule-viewer.js'))->toStartWith('/_molecule/assets/molecule-viewer.js?v=');
    expect(array_values(ViewerAssets::publishPaths())[0])->toStartWith(public_path('vendor/livewire-molecule/'));
})->with([null, '']);

it('uses fixed origins and encodes accepted identifiers', function (MoleculeSource $source, string $url, string $body, MoleculeFormat $format) {
    Http::fake([$url => Http::response($body)]);
    $result = app(MoleculeResolver::class)->resolve($source, new ResolutionContext);
    expect($result->text)->toBe($body)->and($result->format)->toBe($format);
    Http::assertSent(fn (UpstreamRequest $request) => $request->url() === $url);
})->with([
    fn () => [MoleculeSource::pdb('1A?#'), 'https://files.rcsb.org/download/1A%3F%23.pdb', BrowserStructures::pdb('4HHB'), MoleculeFormat::Pdb],
    fn () => [MoleculeSource::pubchemCid('2244'), 'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/2244/SDF?record_type=3d', BrowserStructures::sdf(), MoleculeFormat::Sdf],
    fn () => [MoleculeSource::smiles('C/C=C/C#N'), 'https://cactus.nci.nih.gov/chemical/structure/C/C%3DC/C%23N/sdf', BrowserStructures::sdf(), MoleculeFormat::Sdf],
    fn () => [MoleculeSource::inchi('InChI=1S/C2H6O/c1-2-3/h3H,2H2,1H3'), 'https://cactus.nci.nih.gov/chemical/structure/InChI%3D1S/C2H6O/c1-2-3/h3H%2C2H2%2C1H3/sdf', BrowserStructures::sdf(), MoleculeFormat::Sdf],
]);

it('uses 2d PubChem data when the 3d conformer is missing', function () {
    Http::fake(['https://pubchem.ncbi.nlm.nih.gov/*' => Http::sequence()->push('', 404)->push(BrowserStructures::sdf())]);
    $result = app(MoleculeResolver::class)->resolve(MoleculeSource::pubchemCid('2244'), new ResolutionContext);
    expect($result->format)->toBe(MoleculeFormat::Sdf);
    Http::assertSentCount(2);
    Http::assertSent(fn (UpstreamRequest $request) => str_ends_with($request->url(), '/2244/SDF'));
});

it('rejects invalid CACTUS path segments locally', function (string $source) {
    Http::fake();
    expect(fn () => app(MoleculeResolver::class)->resolve(MoleculeSource::smiles($source), new ResolutionContext))
        ->toThrow(MoleculeException::class, 'invalid-source');
    Http::assertNothingSent();
})->with(['C//C', 'C/../C', './C', 'C/']);

it('caches eligible failures for 30 seconds and retains successful results', function () {
    Http::fake(['https://files.rcsb.org/*' => Http::sequence()->push('', 404)->push(BrowserStructures::pdb('4HHB'))]);
    $resolver = app(MoleculeResolver::class);
    $context = new ResolutionContext;
    $source = MoleculeSource::pdb('4HHB');
    expect(fn () => $resolver->resolve($source, $context))->toThrow(MoleculeException::class, 'upstream');
    expect(fn () => $resolver->resolve($source, $context))->toThrow(MoleculeException::class, 'upstream');
    Http::assertSentCount(1);

    $this->travel(31)->seconds();
    expect($resolver->resolve($source, $context)->text)->toBe(BrowserStructures::pdb('4HHB'));
    expect($resolver->resolve($source, $context)->text)->toBe(BrowserStructures::pdb('4HHB'));
    Http::assertSentCount(2);
});

it('recovers from a cached connection failure', function () {
    $fails = true;
    Http::fake(['https://files.rcsb.org/*' => function () use (&$fails) {
        if ($fails) {
            throw new ConnectionException('fixture connection failure');
        }

        return Http::response(BrowserStructures::pdb('4HHB'));
    }]);
    $resolver = app(MoleculeResolver::class);
    $source = MoleculeSource::pdb('4HHB');
    expect(fn () => $resolver->resolve($source, new ResolutionContext))->toThrow(MoleculeException::class, 'upstream-timeout');
    $fails = false;
    expect(fn () => $resolver->resolve($source, new ResolutionContext))->toThrow(MoleculeException::class, 'upstream-timeout');
    $this->travel(31)->seconds();
    expect($resolver->resolve($source, new ResolutionContext)->format)->toBe(MoleculeFormat::Pdb);
});

it('does not reuse lookup results when caching is disabled', function () {
    config()->set('livewire-molecule.cache.enabled', false);
    Http::fake(['https://files.rcsb.org/*' => Http::response(BrowserStructures::pdb('4HHB'))]);
    $resolver = app(MoleculeResolver::class);
    $resolver->resolve(MoleculeSource::pdb('4HHB'), new ResolutionContext);
    $resolver->resolve(MoleculeSource::pdb('4HHB'), new ResolutionContext);
    Http::assertSentCount(2);
});

it('uses the configured result cache TTL and prefix', function () {
    config()->set('livewire-molecule.cache.ttl', 5);
    config()->set('livewire-molecule.cache.prefix', 'laboratory:');
    Http::fake(['https://files.rcsb.org/*' => Http::response(BrowserStructures::pdb('4HHB'))]);
    $source = MoleculeSource::pdb('4HHB');
    $resolver = app(MoleculeResolver::class);
    $resolver->resolve($source, new ResolutionContext);
    expect(Cache::get('laboratory:v4:'.hash('sha256', serialize([MoleculeResolver::class, 'pdb', '4HHB', 'public']))))->toBe(BrowserStructures::pdb('4HHB'));
    $this->travel(6)->seconds();
    $resolver->resolve($source, new ResolutionContext);
    Http::assertSentCount(2);
});

it('rejects HTML, wrong format, and invalid encoding from upstream', function (string $body) {
    Http::fake(['https://files.rcsb.org/*' => Http::response($body)]);
    expect(fn () => app(MoleculeResolver::class)->resolve(MoleculeSource::pdb('4HHB'), new ResolutionContext))
        ->toThrow(MoleculeException::class, 'invalid-format');
})->with([
    '<html>maintenance</html>',
    fn () => "<!DOCTYPE html>\n".BrowserStructures::pdb('4HHB'),
    fn () => BrowserStructures::sdf(),
    fn () => BrowserStructures::pdb('4HHB')."\xff",
]);

it('retains V3000 and CRLF support', function () {
    $sdf = implode("\r\n", [
        'V3000 sample', 'Workbench', '', '  0  0  0     0  0            999 V3000',
        'M  V30 BEGIN CTAB', 'M  V30 COUNTS 1 0 0 0 0', 'M  V30 BEGIN ATOM',
        'M  V30 1 C 0 0 0 0', 'M  V30 END ATOM', 'M  V30 END CTAB', 'M  END', '$$$$',
    ]);
    expect(app(MoleculeResolver::class)->resolve(MoleculeSource::sdf($sdf), new ResolutionContext)->text)->toBe($sdf);
});

it('accepts the decoded cap and rejects a larger body regardless of Content-Length', function (int $delta) {
    $pdb = BrowserStructures::pdb('4HHB');
    $text = $pdb.str_repeat(' ', MoleculeResolver::MAX_STRUCTURE_BYTES - strlen($pdb) + $delta);
    Http::fake(['https://files.rcsb.org/*' => Http::response($text, 200, ['Content-Length' => '30'])]);
    $resolve = fn () => app(MoleculeResolver::class)->resolve(MoleculeSource::pdb('4HHB'), new ResolutionContext);
    if ($delta > 0) {
        expect($resolve)->toThrow(MoleculeException::class, 'oversize');
    } else {
        expect(strlen($resolve()->text))->toBe(MoleculeResolver::MAX_STRUCTURE_BYTES);
    }
})->with([0, 1]);

it('accepts validated custom results through the PHP resolver', function () {
    app()->bind(MoleculeResolver::class, FixtureResolver::class);
    $molecule = app(MoleculeResolver::class)->resolve(MoleculeSource::pdb('4HHB'), new ResolutionContext);
    expect($molecule->text)->toBe(BrowserStructures::pdb('4HHB'));
    Http::assertNothingSent();
});

it('serves only the digested package assets and can publish the same bytes', function (string $file, string $type) {
    $digest = hash_file('sha256', __DIR__.'/../../resources/assets/'.$file);
    $this->get(ViewerAssets::url($file))->assertOk()
        ->assertHeader('Content-Type', $type)
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertContent(file_get_contents(__DIR__.'/../../resources/assets/'.$file));
    $this->get('/_molecule/assets/'.$file.'?v=unknown')->assertNotFound();
    config()->set('livewire-molecule.assets_path', 'vendor/molecule');
    expect(ViewerAssets::url($file))->toContain('/vendor/molecule/molecule-viewer.'.$digest);
})->with([
    ['molecule-viewer.js', 'application/javascript; charset=UTF-8'],
    ['molecule-viewer.css', 'text/css; charset=UTF-8'],
]);

it('keeps integrity opt-in for the pin and custom URLs', function () {
    expect(ViewerAssets::integrity())->toBeNull();
    config()->set('livewire-molecule.script_integrity', ViewerAssets::DEFAULT_INTEGRITY);
    expect(ViewerAssets::integrity())->toBe(ViewerAssets::DEFAULT_INTEGRITY);
    config()->set('livewire-molecule.script_url', 'https://example.test/3Dmol.js');
    config()->set('livewire-molecule.script_integrity', null);
    expect(ViewerAssets::integrity())->toBeNull();
    config()->set('livewire-molecule.script_integrity', 'sha384-custom');
    expect(ViewerAssets::integrity())->toBe('sha384-custom');
    config()->set('livewire-molecule.script_url', null);
    Livewire::test(Molecule::class)->assertStatus(200);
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
