# Changelog

All notable changes to `georgebuilds/livewire-molecule` are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [4.0.0] - Unreleased

- Deliver resolved PDB and SDF through session-bound grants without including their bytes in Livewire state.
- Add opt-in `structure-ref` input and a replaceable PHP resolver.
- Serve versioned JavaScript and CSS with optional static publishing and support for Livewire CSP-safe mode under the documented policy.
- Replace wire-based structure fields with the async browser accessor. Update published wrappers using the [4.0 upgrade guide](docs/upgrade-to-4.md).

## [3.0.3] - 2026-12-31

### Fixed

- Restored CACTUS resolution for InChI and SMILES with forward-slash bond directions.
- Resolved source changes during Livewire hydration and limited repeated manual refreshes.
- Shortened external connection timeouts, briefly cached lookup failures, and checked PDB and SDF data before caching successful responses.

### Changed

- Documented Livewire request limits for large structures, lazy loading, and the Blade viewer's CSP requirements.

### Known issues

- On PHP 8.6, warnings from Laravel 12's built-in session handlers can cause request failures. The PHP 8.6/Laravel 12 CI jobs use a compatible test session handler.

## [3.0.2] - 2026-12-27

### Changed

- Added PHP 8.6 CI coverage for Laravel 12 and 13, including real WebGL and Livewire rerender tests.

### Fixed

- Released 3Dmol viewer resources when Livewire replaces or removes a molecule.
- Displayed server-side molecule errors during Livewire rerenders and restored the viewer when a valid source returns.

### Known issues

- On PHP 8.6, warnings from Laravel 12's built-in session handlers can cause request failures. The PHP 8.6/Laravel 12 CI jobs use a compatible test session handler.

## [3.0.1] - 2026-12-12

### Added

- Added a runnable Camavel Vue + Inertia example and a matching playground snippet for each preset.

### Changed

- Documented the clean Laravel Blade installation from the aspirin viewer and the separate Camavel Vue + Inertia setup.
- Clarified the 2.0.x package constraint for Livewire 3 applications.

### Fixed

- Batched reactive molecule rebuilds and canceled pending rebuilds on teardown. The playground resumes its canvas renderer if a WebGL preset redraw fails.

## [3.0.0] - 2026-12-09

### Removed

- **Breaking:** Dropped Laravel 11 support. Laravel 12.74.0+ or 13.44.1+ is required.
- **Breaking:** Dropped PHP 8.2 support. PHP 8.3+ is required.

### Changed

- Updated `orchestra/testbench` to `^10.0|^11.0` and removed the Laravel 11 test matrix leg.
- Updated the CI matrix to PHP 8.3-8.5 and Laravel 12-13, and removed the temporary Composer security-policy override for the end-of-life Laravel 11 install.
- Retained the v2.3 security floors: `livewire/livewire` `^4.4.8` and `illuminate/support` `^12.74.0|^13.44.1`.
- Updated README, SECURITY, CONTRIBUTING, `llms.txt`, and the landing page requirement tables for the new support window.
- The component API, configuration keys, and published assets are unchanged.

## [2.3.0] - 2026-12-08

### Added

- Version-pinned default 3Dmol.js 3.0.0 script asset (`https://cdn.jsdelivr.net/npm/3dmol@3.0.0/build/3Dmol-min.js`), replacing the unversioned `3dmol.csb.pitt.edu` URL.
- Optional `script_integrity` config value for Subresource Integrity, rendered with `crossorigin="anonymous"` when set.
- Playwright browser smoke test that loads the Orchestra Workbench, waits for the 3Dmol.js canvas to render, and fails on browser console errors, plus a dedicated CI job.
- `composer audit` CI job and a `--prefer-lowest` minimum-supported dependency job.

### Changed

- Raised `livewire/livewire` to `^4.4.8` and `illuminate/support` to `^11.56.1|^12.74.0|^13.44.1`, excluding versions affected by known authorization-bypass, DOM XSS, TokenGuard, and validation denial-of-service advisories.
- Updated the PHP 8.2–8.5 by Laravel 11–13 CI matrix to install those minimum floors.
- Switched Dependabot Composer strategy to `widen` and added `github-actions` dependency updates.
- Hardened CI workflow: added `push` on `main`, PHP 8.5 matrix coverage, `composer validate --strict`, Pint formatting checks, `--dev` for `orchestra/testbench`, upgraded `actions/checkout` to `v7`, and upgraded `codecov/codecov-action` to `v7`.
- Tightened `laravel/pint` to `^1.0`, widened `pestphp/pest` to support Pest 5 (`^2.0|^3.0|^4.0|^5.0`), and removed `"minimum-stability": "dev"`.

### Deprecated

- **Laravel 11 is end-of-life (2026-03-12) and cannot receive every current security fix.** v2.3 keeps Laravel 11.56.1+ installable for existing applications, but new projects should use Laravel 12.74+ or 13.44+. **v3.0.0 (January 2027) will drop Laravel 11 and PHP 8.2** (PHP 8.2 security support ends 2026-12-31).

### Fixed

- Removed stray markdown formatting from `LICENSE` so GitHub detects the MIT license cleanly.

## [2.2.0] - 2026-12-06

### Added

- Configurable `script_url` in `config/livewire-molecule.php` (defaults to `https://3dmol.csb.pitt.edu/build/3Dmol-min.js`; set to `null` to self-host or bundle 3Dmol.js via Vite).
- Client-side error fallback when 3Dmol.js fails to load or throws during WebGL rendering, replacing the stuck loading spinner.
- Reactive Livewire updates across molecule identifier and display props (`smiles`, `inchi`, `pdb`, `sdf`, `pubchemCid`, `mode`, `style`, `width`, `height`).
- Package hygiene & docs: `CHANGELOG.md`, `SECURITY.md`, `CODE_OF_CONDUCT.md`, `.editorconfig`, `llms.txt`, and `composer.json` `type`/`homepage`/`support` metadata.

### Fixed

- Removed duplicate `x-init="init()"` in `molecule.blade.php` that initialized the Alpine viewer and `$wire.$watch` listeners twice.
- Fixed Alpine `moleculeViewer` reading stale initial `@js(...)` config instead of live `$wire` properties when Livewire props update, and added `wire:ignore` on the canvas container so Livewire morphs preserve the WebGL canvas.
- Cleaned up WebGL contexts (`viewer.clear()` and `WEBGL_lose_context`) before recreating or destroying viewers.
- Requested 3D conformers (`?record_type=3d`) from PubChem SDF endpoint with automatic fallback to 2D SDF when a compound has no 3D conformer.
- URL-encoded `pdb` and `pubchem-cid` path segments when fetching from RCSB PDB and PubChem.
- Fixed PHPStan 2.4 level-10 closure narrowing errors in `Molecule::resolveMoleculeData()`.
- Fixed inaccurate README Reactive Updates example, CDN hostname (`3dmol.csb.pitt.edu`), and `CONTRIBUTING.md` typos/requirements.

## [2.1.0] - 2026-03-16

### Added

- Support for Laravel 13 and Orchestra Testbench 11.
- Local development workbench sandbox (`composer serve`).
- README screenshot (`molecules.png`).

### Changed

- Dropped support for Laravel 10 and Livewire 3; moved to Livewire 4 (`^4.1`).
- Expanded CI matrix across PHP 8.2–8.4 and Laravel 11–13.

## [2.0.2] - 2026-01-27

### Changed

- Bumped minimum PHP requirement to `^8.2`.
- Added Pest 4 support.

## [2.0.1] - 2026-01-27

### Changed

- Relaxed `laravel/pint` dev constraint.

## [2.0.0] - 2026-01-27

### Changed

- **Breaking:** Renamed publishable config file from `config/molecule.php` to `config/livewire-molecule.php` and config key from `molecule` to `livewire-molecule`.
- Raised PHPStan analysis to level 10.
- Added GitHub Actions CI workflow and `CONTRIBUTING.md`.

## [1.0.1] - 2025-12-30

### Fixed

- Improved mouse interaction handling across `interactive`, `rotating`, and `static` modes.

## [1.0.0.0] - 2025-12-30

### Added

- Initial stable release of `georgebuilds/livewire-molecule` with SMILES, InChI, PDB, PubChem CID, and raw SDF support.
