# Security Policy

## Supported versions

Makhzan is pre-1.0; only the latest release receives security fixes.

## Reporting a vulnerability

Email **ahmed@elbanby.com** with the details and a reproduction if possible. Do not open a public issue. You will get an acknowledgement, and a credit in the release notes if you want one.

## Notes for users

- Space credentials are stored encrypted with your `APP_KEY`. Rotate the credentials if the key ever leaks.
- The `local` driver is for development; it stores files under your app's `storage/` directory.
- Makhzan does not authorize calls. Gate space management behind your own admin authorization.
