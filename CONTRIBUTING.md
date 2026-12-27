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

The Playwright suite runs Chromium against Orchestra Workbench. It uses the pinned 3Dmol.js browser bundle from npm to check rendered atoms, WebGL, and Livewire updates through a missing-source error and recovery. CI runs the suite on both Laravel majors under PHP 8.6 as well as the PHP 8.4 smoke job.

On PHP 8.6 with Laravel 12, Pest and Workbench use Symfony's SQLite-backed session handler. Laravel 12's built-in session handlers trigger PHP 8.6 warnings for missing `create_sid()` and `validateId()` methods. The fixture uses PDO SQLite and stays local to package development. Playwright logs PHP diagnostics on the server to keep them out of Livewire responses.

```bash
npm install
npx playwright install chromium
npm run test:browser
```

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
