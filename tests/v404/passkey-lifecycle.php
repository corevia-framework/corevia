<?php

declare(strict_types=1);

namespace CoreviaV404PasskeyLifecycle;

require dirname(__DIR__, 2) . '/autoload.php';

use Corevia\Auth\{
    AuthContext,
    AuthFailure,
    AuthService,
    JsonAuthStore,
    Passkeys,
    PasskeyStore,
    PasskeyVerifier,
    SqlAuthStore
};
use Corevia\Core\Logger;
use Corevia\Http\Request;
use Corevia\Persistence\SqlConnection;

// State-machine fixtures only. The separate real-verifier browser suite tests WebAuthn.
final class FixtureVerifier implements PasskeyVerifier
{
    public function registrationOptions(array $user, string $challenge, array $excluded): array
    {
        return ['challenge' => bin2hex($challenge), 'user' => $user['id']];
    }
    public function requestOptions(string $challenge): array
    {
        return ['challenge' => bin2hex($challenge)];
    }
    public function register(array $credential, array $options): array
    {
        if (($credential['challenge'] ?? null) !== $options['challenge']) {
            throw new \RuntimeException('synthetic-private-verifier-message');
        }
        $encode = static fn(string $value): string => rtrim(
            strtr(base64_encode($value), '+/', '-_'),
            '='
        );
        return [
            'publicKeyCredentialId' => $encode($options['challenge']),
            'credentialPublicKey' => 'fixture-only',
            'userHandle' => $encode(hex2bin($options['user'])),
            'counter' => 0
        ];
    }
    public function verify(array $credential, array $options, array $source): array
    {
        throw new \LogicException('Real assertion verification is tested in the browser suite.');
    }
}
final class Capture implements Logger
{
    public array $records = [];
    public bool $broken = false;
    public function log(string $level, string $message, array $context = []): void
    {
        if ($this->broken) {
            throw new \RuntimeException('synthetic-private-sink');
        }
        $this->records[] = compact('level', 'message', 'context');
    }
}
$checks = 0;
function check(bool $value, string $message): void
{
    global $checks;
    if (!$value) {
        throw new \RuntimeException($message);
    }
    $checks++;
}
function input(array $values): Request
{
    return new Request(
        'POST',
        '/auth/passkeys/register/finish',
        ['content-type' => 'application/json'],
        json_encode($values, JSON_THROW_ON_ERROR)
    );
}
function denied(callable $work, string $code): void
{
    try {
        $work();
    } catch (AuthFailure $error) {
        check($error->errorCode === $code, 'Unexpected denial: ' . $error->errorCode);
        return;
    }
    throw new \RuntimeException('Expected passkey denial: ' . $code);
}
function contract(PasskeyStore $store, string $label): void
{
    $now = 1800000000;
    $clock = static function () use (&$now): int {
        return $now;
    };
    $auth = new AuthService($store, 'https://example.test', ttl: 3600, clock: $clock);
    $logger = new Capture();
    $passkeys = new Passkeys($store, $auth, new FixtureVerifier(), $clock, $logger);
    $user = $store->createUser(
        'lifecycle@example.test',
        'Fixture',
        password_hash('fixture-password-123', PASSWORD_BCRYPT, ['cost' => 4])
    );
    $guest = $auth->open(new Request('GET', '/auth/session'));
    denied(
        fn() => $passkeys->beginRegistration(
            input(['current_password' => 'fixture-password-123', 'label' => 'Fixture']),
            $guest
        ),
        'UNAUTHENTICATED'
    );
    $context = $auth->authenticate($guest, $user);
    check(
        $context->digest !== $guest->digest && $store->session($guest->digest, $now) === null,
        'Authentication must rotate and revoke the old session.'
    );
    $begin = static fn() => $passkeys->beginRegistration(
        input([
            'current_password' => 'fixture-password-123',
            'label' => 'Fixture'
        ]),
        $context
    );
    $expired = $begin();
    $now += 300;
    denied(
        fn() => $passkeys->finishRegistration(input(['credential' => $expired]), $context),
        'PASSKEY_EXPIRED'
    );
    $first = $begin();
    $second = $begin();
    check($first['challenge'] !== $second['challenge'], 'Challenges must be fresh.');
    // One active ceremony per session: an overlapping start supersedes the first.
    denied(
        fn() => $passkeys->finishRegistration(input(['credential' => $first]), $context),
        'PASSKEY_FAILED'
    );
    denied(
        fn() => $passkeys->finishRegistration(input(['credential' => $second]), $context),
        'PASSKEY_EXPIRED'
    );
    check($passkeys->listing($context) === [], 'Rejected ceremonies persisted a credential.');
    check(
        in_array(
            'verification',
            array_column(array_column($logger->records, 'context'), 'stage'),
            true
        ),
        'Missing redacted verification-stage diagnostic.'
    );
    $logger->broken = true;
    $invalid = $begin();
    denied(
        fn() => $passkeys->finishRegistration(
            input(['credential' => ['challenge' => 'wrong']]),
            $context
        ),
        'PASSKEY_FAILED'
    );
    $logger->broken = false;
    $valid = $begin();
    $fresh = $passkeys->finishRegistration(input(['credential' => $valid]), $context);
    check(
        $store->session($context->digest, $now) === null && $fresh->digest !== $context->digest,
        'Enrollment must revoke the previous authority.'
    );
    $list = $passkeys->listing($fresh);
    check(count($list) === 1, 'Valid enrollment not persisted.');
    denied(
        fn() => $passkeys->finishRegistration(input(['credential' => $valid]), $fresh),
        'PASSKEY_EXPIRED'
    );
    denied(
        fn() => $auth->verify(
            new Request('POST', '/auth/passkeys/remove', [
                'origin' => 'https://other.invalid',
                'x-csrf-token' => $fresh->csrf
            ]),
            $fresh
        ),
        'CSRF'
    );
    $removed = $passkeys->remove(
        input(['current_password' => 'fixture-password-123', 'id' => $list[0]['id']]),
        $fresh
    );
    check($passkeys->listing($removed) === [], 'Removed credential remains available.');
    denied(fn() => $passkeys->listing($fresh), 'UNAUTHENTICATED');
    $options = $passkeys->beginRegistration(
        input(['current_password' => 'fixture-password-123', 'label' => 'Fixture']),
        $removed
    );
    $now += 3600;
    denied(
        fn() => $passkeys->finishRegistration(input(['credential' => $options]), $removed),
        'UNAUTHENTICATED'
    );
    $wire = json_encode($logger->records, JSON_THROW_ON_ERROR);
    foreach (
        [
            'fixture-password-123',
            'synthetic-private',
            $user['email'],
            $user['id'],
            $valid['challenge'],
            $context->digest
        ]
        as $secret
    ) {
        check(!str_contains($wire, $secret), 'Private ceremony details reached diagnostics.');
    }
    echo 'PASS ',
        $label,
        " lifecycle/expiry/overlap/replay/removal/session/CSRF/diagnostic privacy\n";
}
$directory = sys_get_temp_dir() . '/corevia-v404-passkeys-' . bin2hex(random_bytes(6));
mkdir($directory, 0700);
try {
    contract(new JsonAuthStore($directory . '/auth.json'), 'JSON');
    if (class_exists(\PDO::class) && in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
        $sql = new SqlAuthStore(new SqlConnection(new \PDO('sqlite::memory:')));
        $sql->migrate();
        contract($sql, 'SQLite');
    } else {
        echo "SKIP SQLite lifecycle: pdo_sqlite unavailable\n";
    }
    echo json_encode(
    [
        'passed' => true,
        'checks' => $checks,
        'scope' => 'state machine only; real-verifier acceptance is separate'
    ],
    JSON_THROW_ON_ERROR
),
        PHP_EOL;
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($directory);
}
