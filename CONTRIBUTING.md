# Contributing

Thanks for considering a contribution.

## Setup

```bash
composer update
composer check   # pint --test, phpstan (level 8), pest
```

All three gates must pass before a PR. Add tests for every behavior change.

## Rules

- `declare(strict_types=1)` in every PHP file.
- Credentials and secrets are never logged, serialized, or returned by the API.
- Driver errors are wrapped in `StorelyException` with a message that never includes credentials or tokens.
- Database changes come with a new migration; published migrations are never edited.

## Reporting security issues

Please see [SECURITY.md](SECURITY.md). Do not open public issues for vulnerabilities.
