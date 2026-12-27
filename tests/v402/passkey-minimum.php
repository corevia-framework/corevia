<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/autoload.php';
$vendor = dirname(__DIR__) . '/v4/passkey-dependencies/vendor/autoload.php';
if (!is_file($vendor)) {
    throw new RuntimeException('Install the locked optional passkey test dependencies first.');
}
$loader = require $vendor;
// Load the real patched constructor before isolating InstalledVersions metadata.
new \Corevia\Auth\WebAuthnVerifier('https://example.test');
$loader->unregister();
$original = \Composer\InstalledVersions::getRawData();
$checks = 0;
try {
    foreach (
        [
            '5.3.0.0',
            '5.3.12.0',
            '5.3.13.0',
            '5.3.17.0',
            '5.3.18.0-beta',
            '5.3.18.0-dev',
            '5.4.0.0',
            '6.0.0.0'
        ]
        as $version
    ) {
        $data = $original;
        $data['versions']['web-auth/webauthn-lib']['version'] = $version;
        \Composer\InstalledVersions::reload($data);
        if (\Composer\InstalledVersions::getVersion('web-auth/webauthn-lib') !== $version) {
            throw new RuntimeException('Version fixture isolation failed.');
        }
        $denied = false;
        try {
            new \Corevia\Auth\WebAuthnVerifier('https://example.test');
        } catch (LogicException $error) {
            $denied = str_contains($error->getMessage(), '5.3.18');
        }
        if (!$denied) {
            throw new RuntimeException(
                'Unsafe or unvalidated dependency version was not rejected: ' . $version
            );
        }
        $checks++;
    }
    $data = $original;
    $data['versions']['web-auth/webauthn-lib']['version'] = '5.3.18.0';
    \Composer\InstalledVersions::reload($data);
    new \Corevia\Auth\WebAuthnVerifier('https://example.test');
    $checks++;
    \Composer\InstalledVersions::reload($original);
    $loader->register(true);
    $verifier = new \Corevia\Auth\WebAuthnVerifier('https://example.test');
    $options = $verifier->requestOptions(random_bytes(32));
    if (
        ($options['rpId'] ?? null) !== 'example.test' ||
        ($options['userVerification'] ?? null) !== 'required'
    ) {
        throw new RuntimeException('Patched verifier request options failed.');
    }
    $checks++;
    // Regression for GHSA-rxc4-cg58-jrpw: a tiny CBOR declaration must throw,
    // rather than requesting PHP_INT_MAX bytes before checking available input.
    $malformed = str_repeat("\0", 32) . "\x81\x00\x00\x00\x01\x5b\x7f\xff\xff\xff\xff\xff\xff\xff";
    $rejected = false;
    try {
        \Webauthn\AuthenticatorDataLoader::create()->load($malformed);
    } catch (\Webauthn\Exception\InvalidDataException) {
        $rejected = true;
    }
    if (!$rejected) {
        throw new RuntimeException('Oversized declared CBOR length was not rejected.');
    }
    $checks++;
    echo json_encode(
        [
            'passed' => true,
            'checks' => $checks,
            'installed' => \Composer\InstalledVersions::getVersion('web-auth/webauthn-lib'),
            'minimum_stable' => '5.3.18'
        ],
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;
} finally {
    \Composer\InstalledVersions::reload($original);
    $loader->register(true);
}
