# Changelog

All notable changes to `rapttor/whop-sdk-php` are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [Unreleased]

## [1.0.0] — 2025-02-25

### Added
- Initial release of the Whop PHP SDK.
- `WhopClient` entry point with lazy-loaded, cached resource accessors.
- Resources: `AccessTokens`, `Apps`, `CheckoutConfigurations`, `Companies`,
  `Experiences`, `Invoices`, `Members`, `Memberships`, `Payments`, `Plans`,
  `Products`, `PromoCodes`, `Refunds`, `Reviews`, `Users`, `Webhooks`.
- Cursor-based `Page` object with auto-pagination via `IteratorAggregate`.
- `HttpClient` backed by cURL with exponential-backoff retry (up to 2 retries
  by default) for connection errors, 408, 409, 429, and 5xx responses.
- Per-request option overrides via `WhopClient::withOptions()`.
- Full typed exception hierarchy: `APIError`, `APIConnectionError`,
  `APITimeoutError`, `APIStatusError`, and HTTP-specific subclasses for
  400 / 401 / 403 / 404 / 422 / 429 / 5xx.
- `Webhooks::verifySignature()` static helper for HMAC-SHA256 webhook
  payload verification.
- PHPUnit 10 test suite covering client, pagination, exceptions, and webhooks.
- PHPStan level-8 static analysis configuration.
- PSR-12 code style with PHP_CodeSniffer.
- GitHub Actions CI across PHP 8.1, 8.2, and 8.3.

[Unreleased]: https://github.com/rapttor/whop-sdk-php/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/rapttor/whop-sdk-php/releases/tag/v1.0.0
