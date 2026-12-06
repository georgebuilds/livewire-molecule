# Changelog

All notable changes to `georgebuilds/livewire-molecule` are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- Switched Dependabot Composer strategy to `widen` and added `github-actions` dependency updates.
- Hardened CI workflow: added `push` on `main`, PHP 8.5 matrix coverage, `composer validate --strict`, Pint formatting checks, `--dev` for `orchestra/testbench`, and upgraded `actions/checkout` to `v7`.
- Tightened `laravel/pint` to `^1.0`, widened `pestphp/pest` to support Pest 5 (`^2.0|^3.0|^4.0|^5.0`), and removed `"minimum-stability": "dev"`.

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
