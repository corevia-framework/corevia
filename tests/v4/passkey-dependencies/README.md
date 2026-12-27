# Optional passkey acceptance dependencies

This private Composer project pins the verifier used by the WebAuthn browser tests. It is not required by ordinary Corevia applications or the default framework test suite. Vendor files stay ignored.

The v4.0.4 candidate locks WebAuthn 5.3.20, CBOR 3.4.3, PKI 1.6.5 and Symfony
Serializer 7.4.27 after an online advisory audit. Only these four patch versions
changed; PHP 8.2 and the existing verifier branch remain supported. The bridge now
refuses WebAuthn versions below stable 5.3.18. Keep advisory blocking enabled.

```sh
composer install --no-interaction --no-scripts --no-plugins
composer audit --locked
```

From the repository root, run `node tests/v4/passkey-browser.mjs` with the tools dependencies and a Playwright Chromium installation, or set `COREVIA_BROWSER` to an installed Chrome executable. Tests use private disposable JSON/SQLite stores and a virtual authenticator, not a person's real device or provider account.
