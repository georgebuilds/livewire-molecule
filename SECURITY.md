# Security Policy

## Supported versions

| Version | Supported |
| ------- | --------- |
| 3.0.x   | Yes (release pending) |
| 2.3.x   | Security fixes only |
| < 2.3   | No        |

## Dependency floors

livewire-molecule 3.0.x requires:

- PHP `^8.3`.
- `livewire/livewire` `^4.4.8` (excludes the `#[Authorize]` authorization bypass fixed in 4.4.8 and the DOM XSS fixed in 4.3.4).
- `illuminate/support` `^12.74.0|^13.44.1` (excludes the TokenGuard bypass fixed in 12.68.0 and 13.27.0, and the validation denial-of-service fixed in 12.74.0 and 13.44.1).

Run `composer audit` after updating. The default 3Dmol.js asset is version-pinned, and Subresource Integrity can be enabled with the `script_integrity` config value.

## PHP 8.2 and Laravel 11 are no longer supported

v3.0.0 drops PHP 8.2 and Laravel 11. PHP 8.2 security support ends 2026-12-31, and Laravel 11 reached end of life on 2026-03-12. Applications that need either should stay on `georgebuilds/livewire-molecule:^2.3`.

## Reporting a vulnerability

Please do not open public GitHub issues for security vulnerabilities.

Instead, report vulnerabilities privately through [GitHub Security Advisories](https://github.com/georgebuilds/livewire-molecule/security/advisories/new) or email `george@georgebuilds.com`. Include:

- A clear description of the vulnerability and affected component or configuration.
- Reproduction steps or a minimal proof of concept.
- Any suggested mitigation or patch, if available.

We aim to acknowledge reports within 72 hours and coordinate disclosure once a fix is verified on `main`.
