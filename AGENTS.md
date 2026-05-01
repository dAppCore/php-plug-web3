# AGENTS.md — php-plug-web3

CorePHP package shape:

- `src/` — PSR-4 `Core\Plug\Web3\\\`
- `tests/` — Pest test suite
- `composer.json` — `    "name": "lthn/php-plug-web3",`, EUPL-1.2, PHP 8.4+

## CI

- `.github/workflows/ci.yml` — Pest + Pint + PHPStan
- `.woodpecker.yml` — mirrored for forge.lthn.sh

## Coding standards

- `declare(strict_types=1);` in every PHP file
- Type hints on every parameter + return type
- Pest test syntax
- PSR-12 via Laravel Pint
