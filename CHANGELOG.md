# Changelog

All notable changes to this package are listed here. Versions follow [Semantic Versioning](https://semver.org).

## [0.1.1] - 2027-01-02

- `$anpay->domains->verification()` and `->check()`: the domain-proof code and the site's domains.
- `Integration\DomainProof`: for plugins, gets the code, writes and serves `/.well-known/anpay-verify.txt`, and asks anpay to check.

## [0.1.0] - 2026-12-30

First public release.

- Checkout sessions: create, retrieve, cancel.
- Available gateways and client status.
- Return confirmation (`confirmReturn`, `ReturnResult::verify`).
- Webhook signature check (`Webhook::constructEvent`).
- Retries that reuse the Idempotency-Key, typed exceptions, optional request signing, `Money` helper.
- No dependencies beyond ext-curl and ext-json.

[0.1.1]: https://github.com/acindyan-anpay/anpay-php/releases/tag/v0.1.1
[0.1.0]: https://github.com/acindyan-anpay/anpay-php/releases/tag/v0.1.0
