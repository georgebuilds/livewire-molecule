# Contributing

Thanks for helping improve Livewire Molecule. This project is a Laravel Livewire wrapper around 3Dmol.js for rendering 3D molecular structures.

## Development setup

- PHP 8.2+
- Composer
- Laravel 11.56.1+, 12.74.0+, or 13.44.1+ (with Livewire 4.4.8+)
- Node.js 22+ and Playwright for the browser smoke test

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

The Playwright smoke test loads the Orchestra Workbench, waits for the 3Dmol.js canvas, and fails on browser console errors:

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
