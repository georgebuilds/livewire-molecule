# Upgrade to Livewire Molecule 4

Livewire Molecule 4 moves resolved structures to a same-origin download. The `<livewire:molecule>` alias, five legacy inputs and their priority, stable keys, display props and `refresh()` action remain available. The [installation requirements](../README.md#requirements) still apply.

## Upgrade the package and check the ticket store

```bash
composer require "georgebuilds/livewire-molecule:^4.0"
```

Identifier and reference viewers need a Laravel `web` session and a persistent ticket store with atomic locks. By default, grants use the application's default cache store. Set `livewire-molecule.tickets.store` to a separate store if needed. The application's default cache store still needs atomic locks for public lookups, even when result caching is disabled. Use shared session and cache storage across workers or servers. Configure the database cache tables if using Laravel's database cache. See [deployment and policy](viewer-deployment.md) for the app's guard, tenant and asset settings.

If you published `config/livewire-molecule.php`, compare it with the [defaults](../config/livewire-molecule.php). Integrity remains opt-in for the pinned 3Dmol.js CDN URL and custom URLs. Keep an explicit `script_integrity` hash only when it matches the configured script bytes. See the [SRI example](../README.md#self-hosting--content-security-policy-csp) for the default URL. For a self-bundled global, keep `script_url` set to `null`. Rebuild Laravel's config, route and view caches as part of the normal deployment.

## Replace a published Blade view

If your app published `resources/views/vendor/livewire-molecule/components/molecule.blade.php`, save it and move your wrapper classes and layout hooks onto the new wrapper. A stale 3.x view can fail with an undefined `$moleculeData` or produce no viewer.

```blade
<div class="molecule-viewer-container project-viewer" data-molecule-viewer>
    @include('livewire-molecule::components.viewer', ['viewerState' => $viewerState])
</div>
```

The scaffold owns the state node, ignored canvas, loading and retry UI, and package assets. Keep the scaffold inside the Livewire root. The `molecule-views` publish tag copies the wrapper. Removing the old override uses the shipped wrapper. When maintaining a fully custom scaffold, retain the data selectors and keep the state node outside the ignored canvas.

## Move PHP readers and component fetch hooks

Replace `$component->moleculeData`, `$component->moleculeFormat` and calls to `resolveMoleculeData()` with the resolver. `ResolvedMolecule` holds exact UTF-8 `text` and a `MoleculeFormat` enum with `pdb` and `sdf` values. Construct the context from a trusted authorization boundary.

```php
use GeorgeBuilds\Molecule\MoleculeResolver;
use GeorgeBuilds\Molecule\MoleculeSource;
use GeorgeBuilds\Molecule\ResolutionContext;

$context = app(ResolutionContext::class);
$result = app(MoleculeResolver::class)->resolve(MoleculeSource::pdb($pdbId), $context);
analyseStructure($result->text, $result->format->value);
```

Move protected fetch overrides to a subclass of `MoleculeResolver`. For example, a mirror of public PDB data can keep its existing `protected function fetchFromPdb(string $pdbId): string` method. Bind the subclass in your app service provider.

```php
$this->app->scoped(MoleculeResolver::class, MirrorMoleculeResolver::class);
```

The other fetch hooks are `fetchFromPubChem(string $cid)`, `convertSmilesToSdf(string $smiles)` and `convertInchiToSdf(string $inchi)`. Each returns a string. The common resolver pipeline validates inputs and hook outputs. It throws `MoleculeException` with a safe `reason` on lookup or validation failure. Custom resolvers skip shared result caching by default. A public mirror can opt in by implementing `protected function publicCacheScope(MoleculeSource $source, ResolutionContext $context): ?string` and returning a scope string specific to the mirror. Keep application-specific display overrides in the component.

## Move browser readers

After the package runtime and target viewer are attached, read the current revision asynchronously from an external app script.

```js
const root = document.querySelector('[data-molecule-viewer]')
const { text, format } = await window.LivewireMolecule.getStructure(root)
exportStructure(text, format)
```

The promise joins the viewer's existing load. It rejects with an error carrying a `code` if the load fails, the revision is superseded, or the viewer unmounts. Listen for `molecule:status` on the root for `event.detail.code` and `event.detail.format`. Update an accepted source via the parent Livewire component to change the molecule. The v3 public format, error and resolved data fields have been removed.

## Move large or private SDF files to references

Use `:sdf="$sdfContent"` for small public SDF values. For larger or private data, store the structure in your app and pass a short opaque reference.

```blade
<livewire:molecule
    :key="'entry-'.$slotId"
    :structure-ref="$entry->viewer_reference"
    :style="$style"
/>
```

[Implement a reference policy](viewer-deployment.md#authorize-private-references) before using the prop. References are exclusive with the five legacy sources. A package grant is session-bound and expires after ten minutes. `refresh()` renews it using the same cache policy as the original lookup.
