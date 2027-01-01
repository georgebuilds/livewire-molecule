# Contributing

Thanks for helping improve Livewire Molecule. This project is a Laravel Livewire wrapper around 3Dmol.js for rendering 3D molecular structures.

## Development setup

- PHP 8.3+
- Composer
- Laravel 12.74.0+ or 13.44.1+ (with Livewire 4.4.8+)
- Node.js 24+ and Playwright for the browser smoke test

Install dependencies (or bootstrap a fresh git worktree):

```bash
composer install
# Or use the idempotent worktree scripts:
composer tree:bootstrap
composer tree:teardown
```

Preview the component locally in a browser via Orchestra Workbench:

```bash
composer serve
```

## Running tests, static analysis, and linting

This package targets **PHPStan level 10** and formats PHP code with **Laravel Pint**.

```bash
# Run everything (PHPStan, Pest, Pint)
composer check

# Or individually:
composer analyze
composer test
composer lint
```

The Playwright suite runs Chromium against Orchestra Workbench. It uses the pinned 3Dmol.js browser bundle from npm to check rendered atoms and WebGL, raw and downloaded structures, Livewire commits, cancellation and teardown, navigation, and a nonce-based CSP fixture. CI runs the suite on both Laravel majors under PHP 8.6 as well as the PHP 8.4 smoke job.

On PHP 8.6 with Laravel 12, Pest and Workbench use Symfony's SQLite-backed session handler. Laravel 12's built-in session handlers trigger PHP 8.6 warnings for missing `create_sid()` and `validateId()` methods. The fixture uses PDO SQLite and stays local to package development. Playwright logs PHP diagnostics on the server to keep them out of Livewire responses.

```bash
npm install
npx playwright install chromium
npm run test:browser
```

Set `MOLECULE_ALL_BROWSERS=1` to add Playwright Firefox, WebKit, Android Chrome emulation and Mobile Safari emulation. Install those engines with `npx playwright install firefox webkit`. These profiles exercise emulated viewport and touch settings. Qualify native Safari and physical phone GPUs separately.

To use the full PDB qualification fixtures, set `MOLECULE_FIXTURES` to a directory with `4HHB.pdb` and `6VXX.pdb` from RCSB. The Workbench defaults to small deterministic PDB fixtures so the browser suite runs without external structure-provider calls. Keep Composer's security policy enabled in CI. Exact historical versions can be blocked by current advisories even when they satisfy the package constraint.

After changing either package asset, update its SHA-256 digest in `resources/assets/manifest.php`. The PHP asset test compares the manifest, served bytes and published URL.

The installed-app CI jobs install an archive of the tested commit in fresh Laravel apps. They exercise the database and file cache stores with production config and route caches. To run the installed suite locally with a compatible PHP version and PDO SQLite:

```bash
app_dir="$(mktemp -d)/molecule-consumer"
bash tests/Installed/setup.sh 13 "$app_dir"
export MOLECULE_INSTALLED_APP="$app_dir" MOLECULE_EXPECT_CACHED_APP=1
export MOLECULE_EXPECT_RESTRICTED_CACHE=1
export APP_ENV=production APP_DEBUG=false
for store in database file; do
  export CACHE_STORE="$store"
  php "$app_dir/artisan" config:cache
  php "$app_dir/artisan" route:cache
  npm run test:browser
done
```

For Laravel 12 use `setup.sh 12` with PHP 8.4 and leave `MOLECULE_EXPECT_RESTRICTED_CACHE` unset.

## Coding standards

- Use explicit parameter, return, and property types.
- Prefer small, focused changes with clear names.
- Keep Blade and Alpine/JS changes in sync with Livewire props.

## Pull requests

Please include:

- A brief summary of the change and why it is needed.
- Automated tests covering the behavior (or a clear manual test plan for browser-only changes).
- Documentation updates for any new options, props, or behavior.

## Security

Do not include secrets or API keys. Please see [SECURITY.md](SECURITY.md) for private vulnerability reporting instructions.
