# Livewire Molecule

[![Latest Version on Packagist](https://img.shields.io/packagist/v/georgebuilds/livewire-molecule.svg)](https://packagist.org/packages/georgebuilds/livewire-molecule)
[![Total Downloads](https://img.shields.io/packagist/dt/georgebuilds/livewire-molecule.svg)](https://packagist.org/packages/georgebuilds/livewire-molecule)
[![CI](https://github.com/georgebuilds/livewire-molecule/actions/workflows/ci.yml/badge.svg)](https://github.com/georgebuilds/livewire-molecule/actions/workflows/ci.yml)
[![codecov](https://codecov.io/gh/georgebuilds/livewire-molecule/graph/badge.svg?branch=main)](https://codecov.io/gh/georgebuilds/livewire-molecule)
[![License](https://img.shields.io/packagist/l/georgebuilds/livewire-molecule.svg)](LICENSE)

A Laravel Livewire component for 3D molecular visualization powered by [3DMol.js](https://3dmol.csb.pitt.edu/).

See the [upgrade guide](docs/upgrade-to-4.md) and [release notes](docs/releases/4.0.0.md) for Livewire Molecule 4.0.

[Rotate aspirin in your browser and copy the Livewire component.](https://georgebuilds.github.io/livewire-molecule/#dmol-container)

<img src="./.github/molecules.png" alt="Molecule visualization" />

## Render aspirin in Blade

Choose **Blade + Livewire** when your Laravel page is a `.blade.php` view. Your Laravel app resolves and caches the PubChem structure. Choose **Vue + Inertia** for a Vue page using the [Camavel example](https://github.com/georgebuilds/livewire-molecule/tree/main/examples/camavel). That path uses Camavel v0.2.0 with its pinned toolchain and Node.js 24+. The snippet imports the example’s Vue component and bundled SDF file.

For a fresh Blade app, use Composer 2 and PHP 8.3+ with [Laravel’s required PHP extensions](https://laravel.com/docs/12.x/deployment#server-requirements), including PDO SQLite for the default database and the DOM and XML extensions for the scaffold’s development dependencies. The package requires Laravel `^12.74.0` or `^13.44.1` and installs Livewire `^4.4.8` with Alpine.js. The aspirin lookup needs HTTPS from PHP to `pubchem.ncbi.nlm.nih.gov`, and the browser needs WebGL and access to `cdn.jsdelivr.net` for 3Dmol.js.

```bash
composer create-project laravel/laravel aspirin "^12.0"
cd aspirin
composer require "georgebuilds/livewire-molecule:^4.0"
```

Open the [aspirin viewer](https://georgebuilds.github.io/livewire-molecule/#dmol-container) and copy the **Blade + Livewire** snippet. Replace `resources/views/welcome.blade.php` in the fresh app with this page, pasting the snippet inside the body. Laravel already serves this view at `/`.

```blade
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>Aspirin</title></head>
<body>
    <livewire:molecule pubchem-cid="2244" style="ball-and-stick" mode="rotating" />
</body>
</html>
```

Run `php artisan serve` and open the URL it prints. You should see a rotating ball-and-stick model of aspirin. This Blade page uses Livewire’s automatic asset loading.

## Features

- 🧪 Multiple input formats: SMILES, InChI, PDB ID, PubChem CID (3D conformers with 2D fallback), or raw SDF data
- 🔑 Opt-in application references for larger or private PDB and SDF structures
- 🎨 Multiple visualization styles: `stick`, `sphere`, `ball-and-stick`, `cartoon`, `line`, `cross`
- 🔄 Three display modes: `interactive`, `rotating`, `static`
- ⚡ Reactive molecule, mode, style, width, and height updates from Livewire parent components
- 🎯 Automatic 3D coordinate generation from SMILES/InChI
- 🔒 Configurable 3Dmol.js script URL for self-hosting or offline use, with optional Subresource Integrity

## Requirements

- PHP 8.3+ (PHP 8.2 is outside the package's supported range)
- Laravel 12.74.0+ or 13.44.1+
- Livewire 4.4.8+ *(for Livewire 3.x on Laravel 10–12, install the 2.0.x line with `composer require "georgebuilds/livewire-molecule:~2.0.2"`)*
- Alpine.js (included with Livewire)

### Platform support

| Laravel | Constraint | PHP tested in CI | Status |
|---------|------------|------------------|--------|
| 12 | `^12.74.0` | 8.3–8.6 | Supported (security fixes until 2027-02-24). |
| 13 | `^13.44.1` | 8.3–8.6 | Supported (until 2028-03-17). |

On PHP 8.6, warnings from Laravel 12's built-in session handlers can cause request failures. The Laravel 12 CI jobs use a compatible handler in the [test setup](CONTRIBUTING.md#running-tests-static-analysis-and-linting).

> **Upgrading from 3.x?** Read the [4.0 upgrade guide](docs/upgrade-to-4.md) for published views, resolver hooks, browser readers and ticket storage.

## Installation

```bash
composer require "georgebuilds/livewire-molecule:^4.0"
```

### Cache requirements

Identifier and reference viewers use Laravel's `web` session and a persistent ticket store with atomic locks. The application's default cache store also needs atomic locks for public lookups, even when result caching is disabled or tickets use a separate store. A standard Laravel app can use its database cache with its cache tables in place. See [structure delivery and deployment](docs/viewer-deployment.md).

To customize configuration or the Blade wrapper, publish them with:

```bash
php artisan vendor:publish --tag=molecule-config
php artisan vendor:publish --tag=molecule-views
```

## Usage

### Basic Usage

```blade
{{-- From SMILES notation --}}
<livewire:molecule smiles="CCO" />

{{-- From PDB ID --}}
<livewire:molecule pdb="1CRN" />

{{-- From PubChem CID --}}
<livewire:molecule pubchem-cid="2244" />

{{-- From InChI --}}
<livewire:molecule inchi="InChI=1S/C2H6O/c1-2-3/h3H,2H2,1H3" />

{{-- From raw SDF data --}}
<livewire:molecule :sdf="$sdfContent" />
```

### Display Modes

```blade
{{-- Interactive (default) - user can rotate/zoom --}}
<livewire:molecule smiles="CCO" mode="interactive" />

{{-- Rotating - auto-rotates on Y axis --}}
<livewire:molecule smiles="CCO" mode="rotating" />

{{-- Static - no interaction --}}
<livewire:molecule smiles="CCO" mode="static" />
```

### Visualization Styles

```blade
<livewire:molecule smiles="CCO" style="stick" />
<livewire:molecule smiles="CCO" style="sphere" />
<livewire:molecule smiles="CCO" style="ball-and-stick" />
<livewire:molecule smiles="CCO" style="cartoon" /> {{-- Best for proteins --}}
<livewire:molecule smiles="CCO" style="line" />
<livewire:molecule smiles="CCO" style="cross" />
```

### Customizing Appearance

```blade
<livewire:molecule
    smiles="c1ccccc1"
    mode="interactive"
    style="ball-and-stick"
    background-color="#1a1a2e"
    width="500px"
    height="400px"
/>
```

### Advanced 3Dmol Options

Pass additional 3Dmol.js options through the Livewire wrapper:

```blade
<livewire:molecule
    smiles="CCO"
    :viewer-options="['backgroundAlpha' => 0.0, 'disableFog' => true]"
    :model-options="['keepH' => true]"
    :style-options="['stick' => ['radius' => 0.2]]"
/>
```

Config defaults in `viewer_options`, `model_options`, and `style_options` are merged with these props at the top level, so a prop value replaces the configured value for the same key. Style groups are then deep-merged into the selected base style in the browser.

### Reactive Updates

The viewer updates automatically when a bound molecule input or the `mode`, `style`, `width`, or `height` prop changes in a parent Livewire component.

The component reads `background-color`, `viewer-options`, `model-options`, and `style-options` when it mounts. Remount the component to apply new values from the parent.

The example below binds molecule, style, and mode props from a parent.

```php
// app/Livewire/MoleculeExplorer.php
namespace App\Livewire;

use Livewire\Component;

class MoleculeExplorer extends Component
{
    public string $currentSmiles = 'CCO';

    public string $style = 'ball-and-stick';

    public string $mode = 'interactive';

    public function render()
    {
        return view('livewire.molecule-explorer');
    }
}
```

```blade
{{-- resources/views/livewire/molecule-explorer.blade.php --}}
<div>
    <select wire:model.live="currentSmiles">
        <option value="CCO">Ethanol</option>
        <option value="CC(=O)O">Acetic Acid</option>
        <option value="c1ccccc1">Benzene</option>
    </select>

    <select wire:model.live="style">
        <option value="stick">Stick</option>
        <option value="ball-and-stick">Ball and Stick</option>
        <option value="sphere">Sphere</option>
    </select>

    <livewire:molecule
        :smiles="$currentSmiles"
        :style="$style"
        :mode="$mode"
    />
</div>
```

You can also re-resolve the current molecule with the public `refresh()` Livewire action. It uses the configured structure cache and accepts one manual refresh per viewer every two seconds.

### Lazy loading and large structures

Use Livewire's `lazy` option to load a viewer when it enters the viewport:

```blade
<livewire:molecule lazy pdb="1CRN" />
```

The real mount happens in a later Livewire request. After it mounts, the browser fetches the structure while loading 3Dmol.js. Eager viewers start immediately. Use `defer` to mount after the initial page load.

Resolved identifier and reference data leave Livewire state. The structure route accepts up to **8 MiB decoded** per response. Raw `sdf` remains in the child snapshot. Start under **128 KiB per raw prop** and measure the entire Livewire update, including the parent's state and any lazy mount parameters. Livewire 4.4.8 defaults to a **1 MiB** update cap via `livewire.payload.max_size`. Aim to stay below half of the configured cap.

### Application-owned structures

Pass a short opaque reference with `:structure-ref="$entry->viewer_reference"`. Store and authorize the structure in your app using the [reference resolver hooks](docs/viewer-deployment.md#authorize-private-references). Keep other source props empty when supplying a reference.

### Reading structures

In PHP, `MoleculeResolver::resolve($source, $context)` resolves a source supplied by your application. In JavaScript, `window.LivewireMolecule.getStructure(root)` reads the structure currently shown in a viewer. The [upgrade guide](docs/upgrade-to-4.md) includes both examples.

## Component Props

| Prop | Type | Default | Reactive | Description |
|------|------|---------|----------|-------------|
| `smiles` | `?string` | `null` | Yes | SMILES string converted via NCI CACTUS |
| `inchi` | `?string` | `null` | Yes | InChI string converted via NCI CACTUS |
| `pdb` | `?string` | `null` | Yes | RCSB PDB ID (e.g., `1CRN`) |
| `pubchem-cid` | `?string` | `null` | Yes | PubChem CID (requests 3D SDF with 2D fallback) |
| `sdf` | `?string` | `null` | Yes | Small raw SDF content |
| `structure-ref` | `?string` | `null` | Yes | Exclusive application reference requiring a resolver policy |
| `mode` | `string` | `'interactive'` | Yes | `'interactive'`, `'rotating'`, or `'static'` |
| `style` | `string` | `'stick'` | Yes | `'stick'`, `'sphere'`, `'ball-and-stick'`, `'cartoon'`, `'line'`, or `'cross'` |
| `background-color` | `?string` | config (`'#ffffff'`) | No (mount only) | Viewer background CSS color |
| `width` | `string` | `'100%'` | Yes | Container CSS width |
| `height` | `string` | `'400px'` | Yes | Container CSS height |
| `viewer-options` | `array` | config (`[]`) | No (mount only) | Extra options passed to `$3Dmol.createViewer()` |
| `model-options` | `array` | config (`[]`) | No (mount only) | Extra options passed to `viewer.addModel()` |
| `style-options` | `array` | config (`[]`) | No (mount only) | Style overrides deep-merged into `viewer.setStyle()` |

## Configuration

```php
// config/livewire-molecule.php

return [
    // Default background color
    'default_background' => '#ffffff',

    // Total HTTP timeout per external request (seconds)
    'timeout' => 10,

    // URL for the 3Dmol.js script (set to null if self-bundled via Vite)
    'script_url' => 'https://cdn.jsdelivr.net/npm/3dmol@3.0.0/build/3Dmol-min.js',

    // Optional Subresource Integrity hash for script_url; rendered when set
    'script_integrity' => null,

    // Set a path under public/ to serve statically published assets
    'assets_path' => '',

    // Defaults to the application cache with the `web` middleware group
    'tickets' => ['store' => '', 'middleware' => []],

    // Default 3Dmol.js options
    'viewer_options' => [],
    'model_options' => [],
    'style_options' => [],

    // Cache settings for resolved molecules
    'cache' => [
        'enabled' => true,
        'ttl' => 60 * 60 * 24, // 24 hours
        'prefix' => 'molecule_',
    ],
];
```

### Self-Hosting & Content Security Policy (CSP)

By default, the component loads a version-pinned 3Dmol.js 3.0.0 asset from `https://cdn.jsdelivr.net/npm/3dmol@3.0.0/build/3Dmol-min.js`. Pinning the version means a future 3Dmol.js major is not served silently.

To self-host 3Dmol.js or pin a different version, override `script_url` in `config/livewire-molecule.php` (for example `/vendor/3dmol/3Dmol-min.js`). If you bundle 3Dmol.js yourself (e.g. via Vite and expose `window.$3Dmol`), set `'script_url' => null` to omit the external `<script>` tag.

For extra supply-chain protection, set `script_integrity` to a Subresource Integrity (SRI) hash. When set, the component renders `integrity` and `crossorigin="anonymous"` on the script tag. The recorded hash for the default versioned asset is:

```php
'script_integrity' => 'sha384-im1q6KeE/I9CzisqKyDaaKEOraUbZkj2RCRtmq8lpMuZJTjPhLB1xXd8ZzMhxX3R',
```

Integrity is opt-in for both the default CDN and custom script URLs. Clear or replace an explicit hash when switching to different bytes. Cross-origin SRI requires CORS from the serving host.

The external package runtime supports [Livewire CSP-safe mode](https://livewire.laravel.com/docs/4.x/csp) with a compatible nonce and policy. See the [CSP fixture policy and deployment guidance](docs/viewer-deployment.md#content-security-policy) for script, style and connection directives.

## Input Format Priority

When multiple identifiers are provided, the component uses this priority:

1. `sdf` (raw data, no API call needed)
2. `pdb` (fetches from RCSB PDB)
3. `pubchem-cid` (fetches 3D SDF from PubChem, falling back to 2D SDF if no 3D conformer exists)
4. `smiles` (converts via NCI CACTUS)
5. `inchi` (converts via NCI CACTUS)

## External APIs Used

This package relies on these free public APIs for structure retrieval and conversion:

| API | Purpose | Rate Limits |
|-----|---------|-------------|
| [RCSB PDB](https://www.rcsb.org/) | Fetch protein structures | Generous |
| [PubChem](https://pubchem.ncbi.nlm.nih.gov/) | Fetch compound structures | 5 req/sec |
| [NCI CACTUS](https://cactus.nci.nih.gov/) | SMILES/InChI → 3D conversion | Best effort |

The `timeout` setting applies per request (10 seconds by default) and the connection timeout is at most 3 seconds. A PubChem 3D lookup that returns 404 can make a second request for 2D data. External structures must contain recognizable PDB or SDF records, use UTF-8 text and be at most 8 MiB decoded. When caching is enabled, qualifying failures such as missing structures, timeouts and malformed responses are cached for 30 seconds. Successful responses use `cache.ttl`.

For production use with high traffic, consider implementing your own conversion service or caching aggressively.

## Troubleshooting

### "Unable to load the molecule structure"

- Verify the identifier is valid and the source has a structure in the requested format.
- Check the Laravel logs for details from the external lookup.
- Allow the brief failure cache to expire before retrying after an outage.

### Molecule appears blank or shows a 3Dmol.js load error

- Check the browser console for JavaScript or CSP errors
- Ensure `cdn.jsdelivr.net` (or your configured `script_url` host) is reachable from the browser
- Inspect the viewer’s status and the named `molecule.structure` request in the browser. Check that the session and ticket store are available.

### External API requests fail in production

**This package requires outbound HTTP access** to external APIs for SMILES/InChI conversion and PubChem/PDB data fetching.

**Laravel Vapor**: Enable outbound HTTP in your `vapor.yml`:
```yaml
id: your-project-id
name: your-project-name
environments:
  production:
    egress: true  # Enable outbound HTTP
```

**Other platforms**: Ensure your server/firewall allows outbound HTTPS to:
- `cactus.nci.nih.gov` (SMILES/InChI conversion)
- `pubchem.ncbi.nlm.nih.gov` (PubChem data)
- `files.rcsb.org` (PDB structures)

And ensure your browser / Content Security Policy allows loading `cdn.jsdelivr.net` (or your configured `script_url` host; unless `script_url` is self-hosted or `null`).

**Workaround**: Use raw SDF data instead of SMILES/PubChem CIDs to avoid external server-side API calls:
```blade
<livewire:molecule :sdf="$sdfData" />
```

## Upgrade guides

- [Upgrade from 3.x to 4.x](docs/upgrade-to-4.md)
- [4.0 release notes](docs/releases/4.0.0.md)

### Upgrade from 2.x to 3.x

v3 drops Laravel 11 and PHP 8.2 support. The component API, configuration keys, and published assets are unchanged.

1. Upgrade the application to PHP 8.3 or newer.
2. Upgrade Laravel to 12.74.0+ or 13.44.1+, and Livewire to 4.4.8+.
3. Update the package:

```bash
composer require georgebuilds/livewire-molecule:^3.0
```

Livewire 4 applications that cannot move off Laravel 11 or PHP 8.2 should stay on `georgebuilds/livewire-molecule:^2.3`.

## Upgrade Guide (v1 → v2)

v2 renames the publishable config file and config key.

1. Republish config:
```bash
php artisan vendor:publish --tag=molecule-config
```

2. Update config usage:
- File moved from `config/molecule.php` to `config/livewire-molecule.php`
- Config key changed from `molecule` to `livewire-molecule`

If you referenced config values in your app, update:

```php
// v1
config('molecule.default_background');

// v2
config('livewire-molecule.default_background');
```

## Camavel Vue + Inertia example

The [playground](https://georgebuilds.github.io/livewire-molecule/) generates Vue and Livewire snippets from the selected molecule, representation, and display mode. The [runnable Camavel example](examples/camavel/) uses bundled raw SDF with client-side 3Dmol.js and WebGL. Structure lookup and server-side caching are part of the PHP component.

## Local Development

To preview the component in a real browser while working on the package:

```bash
composer serve
```

Then open [http://localhost:8000](http://localhost:8000) to see a live demo page with multiple molecule examples rendered using the actual component.

### Git Worktrees

To spin up or clean down a git worktree while reusing Composer's shared global cache across sibling worktrees:

```bash
composer tree:bootstrap   # Install/hydrate vendor/ via the shared Composer cache
composer tree:teardown    # Remove worktree-local artifacts (vendor/, caches, coverage)
```

## Testing & Quality Checks

```bash
composer check   # PHPStan (level 10), Pest, and Pint
composer test    # Pest test suite
composer analyze # PHPStan static analysis
composer lint    # Laravel Pint formatting
```

Browser smoke tests use [Playwright](https://playwright.dev/) and are development-only. They start the Orchestra Workbench server, load the sandbox, wait for a rendered 3Dmol.js canvas, and fail on browser console errors:

```bash
npm install
npx playwright install chromium
npm run test:browser
```

## Acknowledgments

- [3DMol.js](https://3dmol.csb.pitt.edu/) - BSD-3-Clause licensed molecular viewer
- [NCI CACTUS](https://cactus.nci.nih.gov/) - Chemical structure conversion service
- [PubChem](https://pubchem.ncbi.nlm.nih.gov/) - Chemical compound database

## License

MIT License. See [LICENSE](LICENSE) for details.

This package loads [3DMol.js](https://3dmol.csb.pitt.edu/) 3.0.0 (licensed under BSD-3-Clause) at runtime from a version-pinned CDN asset by default.
