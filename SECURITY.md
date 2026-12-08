# Security Policy

## Supported versions

| Version | Supported |
| ------- | --------- |
| 2.3.x   | Yes       |
| < 2.3   | No        |

## Dependency floors

livewire-molecule 2.3.x requires:

- `livewire/livewire` `^4.4.8` (excludes the `#[Authorize]` authorization bypass fixed in 4.4.8 and the DOM XSS fixed in 4.3.4).
- `illuminate/support` `^11.56.1|^12.74.0|^13.44.1` (excludes the TokenGuard bypass fixed in 11.56.1, 12.68.0, and 13.27.0, and the validation denial-of-service fixed in 12.74.0 and 13.44.1).

Run `composer audit` after updating. The default 3Dmol.js asset is version-pinned, and Subresource Integrity can be enabled with the `script_integrity` config value.

## Laravel 11 is end-of-life

Laravel 11 reached end of life on 2026-03-12. The newest Laravel security advisories have no 11.x fix, so no Laravel 11 release can receive every current security fix. Version 2.3 keeps Laravel 11.56.1+ installable for existing applications, but it is a legacy compatibility path: Composer audit results for a Laravel 11 application can include advisories that upstream will not patch on that branch.

New projects should use Laravel 12.74+ or 13.44+. **v3.0.0 (January 2027) will drop Laravel 11 and PHP 8.2** (PHP 8.2 security support ends 2026-12-31).

## Reporting a vulnerability

Please do not open public GitHub issues for security vulnerabilities.

Instead, report vulnerabilities privately through [GitHub Security Advisories](https://github.com/georgebuilds/livewire-molecule/security/advisories/new) or email `george@georgebuilds.com`. Include:

- A clear description of the vulnerability and affected component or configuration.
- Reproduction steps or a minimal proof of concept.
- Any suggested mitigation or patch, if available.

We aim to acknowledge reports within 72 hours and coordinate disclosure once a fix is verified on `main`.
