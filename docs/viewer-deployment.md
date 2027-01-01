# Structure delivery and deployment

The package serves its JavaScript and CSS automatically. Identifier and reference viewers start a same-origin structure request when the viewer attaches. Laravel mounts and renders the component without waiting for the public structure provider.

## Configure cache stores for 4.0

The application's default cache store must support atomic locks for public lookups, including when `cache.enabled` is false. Identifier and reference viewers also need a persistent ticket store with atomic locks. With `tickets.store` set to null or an empty string, tickets use the application's default store. If tickets use a separate store, both requirements still apply. Laravel's database and file stores work with the default serialization policy. In a multi-node deployment, use shared storage for the session, ticket store and public lookup locks.

## Authorize private references

Bind an application resolver and resolve the same actor, guard and tenant on the hosting page, Livewire update route and structure GET. The named `molecule.structure` route uses Laravel's `web` middleware plus `livewire-molecule.tickets.middleware`. Register the same application guard and tenant selectors for your hosting routes and for Livewire's persistent middleware as appropriate. Bind a request-scoped `ResolutionContext` to include the current tenant.

```php
use GeorgeBuilds\Molecule\MoleculeFormat;
use GeorgeBuilds\Molecule\MoleculeResolver;
use GeorgeBuilds\Molecule\ResolutionContext;
use GeorgeBuilds\Molecule\ResolvedMolecule;

final class EntryMoleculeResolver extends MoleculeResolver
{
    protected function canAccessReference(string $reference, ResolutionContext $context): bool
    {
        $entry = Entry::query()->where('tenant_id', $context->scope)
            ->where('viewer_reference', $reference)->first();

        return $entry !== null && $context->actor !== null
            && Gate::forUser($context->actor)->allows('viewStructure', $entry);
    }

    protected function loadReference(string $reference, ResolutionContext $context): ResolvedMolecule
    {
        $entry = Entry::query()->where('tenant_id', $context->scope)
            ->where('viewer_reference', $reference)->firstOrFail();

        return new ResolvedMolecule($this->readPrivateStructure($entry), MoleculeFormat::Sdf);
    }
}
```

In this example, the application imports its `Entry` and Laravel `Gate` classes. Its `readPrivateStructure()` method reads from a private store with the 8 MiB decoded limit enforced during the read. Register the resolver with `$this->app->scoped(MoleculeResolver::class, EntryMoleculeResolver::class)`. Keep the tenant, storage path and credentials on the server. An authorized browser receives the structure text and can save it.

Reference data stays out of the public lookup cache. If the application caches private results in its resolver, scope each entry by tenant and resource revision, including identity where access or content varies by user. The structure route checks access on each GET and again before returning a reference after lookup.

## Size and request limits

- The viewer accepts up to **8 MiB decoded PDB or SDF** per result. The browser limits structure downloads to four at once per tab. WebGL and memory capacity also depend on atom count, representation, device and active viewer count.
- Start below **128 KiB per raw SDF prop** and keep the aggregate Livewire update under **50%** of your configured limit. Validate uploads for size and UTF-8 before binding. The raw prop occupies one child snapshot field; a public parent property can carry its own copy.
- Livewire 4.4.8 defaults to a **1,048,576-byte** JSON update limit via `livewire.payload.max_size` and 200 bundled components. Account for all snapshots, escaped values, updates and calls. PHP and proxies may impose additional limits.
- Eager mounts show a loading state first. Use `lazy` to start on intersection or `defer` to mount after page load. Both add a Livewire mount POST; serialized lazy props can add an encoded copy of raw SDF.
- Public lookup successes are cached for 24 hours by default. Selected failures expire after 30 seconds. `refresh()` uses the same resolver cache. The route budgets are 120 loads per session per minute and 240 per account or IP per minute. Explicit refresh is spaced by two seconds per viewer, with up to 60 per session per minute.

Serve private pages outside shared page and CDN caches. Structure responses send `Cache-Control: private, no-store` and `Cross-Origin-Resource-Policy: same-origin`. Configure access logs, monitoring and tracing to redact the structure route ticket segment and exclude private identifiers and response bodies. On cache eviction or session changes, the browser may need to reload to establish a new viewer.

## Use static assets

Package routes are the default when `assets_path` is null or an empty string. For a static deployment, set `assets_path` to a location under `public/` such as `vendor/livewire-molecule` and publish the digest-named files before switching traffic.

```bash
php artisan vendor:publish --tag=molecule-assets --force
```

Verify the deployed bytes against [the manifest](../resources/assets/manifest.php). Keep the previous digest files during rolling deployment when old pages may still request them. Package-served asset URLs use `?v=<digest>` and return immutable cache headers. A runtime and markup version mismatch tells the viewer to reload or update the published assets. Publishing assets is independent of publishing the configuration or view wrapper.

## Content Security Policy

For Livewire CSP-safe mode, enable `livewire.csp_safe` and generate a fresh request nonce with `Vite::useCspNonce()` before rendering Blade or processing a Livewire update. Livewire and the package use that nonce on their assets. The package runtime passes it to the pinned 3Dmol.js script. A representative policy is:

```http
Content-Security-Policy: default-src 'self'; script-src 'nonce-<request nonce>' 'strict-dynamic'; connect-src 'self'; style-src 'self' 'nonce-<request nonce>'; style-src-attr 'unsafe-inline'
```

The script policy omits `unsafe-eval` and `unsafe-inline`. Livewire and 3Dmol.js can apply styles at runtime, so qualify tighter style directives separately. Verify your host permissions, asset origins and CORS headers when using a CDN or mirror with SRI. When bundling 3Dmol.js yourself, expose `window.$3Dmol` during startup and set `script_url` to `null`. Verify custom vendor builds and browser policies against the rendering fixture.
