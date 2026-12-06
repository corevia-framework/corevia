<?php
declare(strict_types=1);
namespace CoreviaV403Origin;
require dirname(__DIR__, 2) . '/autoload.php';
use Corevia\Http\{WebOrigin, TrustedProxy, Request, Response, ErrorPage};
use Corevia\Auth\{AuthService, JsonAuthStore, SessionMiddleware, AuthFailure};
$checks = 0;
function check(bool $ok): void
{
    global $checks;
    if (!$ok) {
        throw new \RuntimeException('V403 origin regression failed.');
    }
    $checks++;
}
function rejects(callable $work): void
{
    try {
        $work();
    } catch (\Throwable) {
        check(true);
        return;
    }
    throw new \RuntimeException('Expected rejection.');
}
$environment = getenv('APP_ENV');
$debug = getenv('APP_DEBUG');
$tls = getenv('APP_HTTPS');
$trusted = getenv('COREVIA_TRUSTED_PROXIES');
$base = dirname(__DIR__, 2) . '/storage/v403-origin-' . bin2hex(random_bytes(6));
mkdir($base, 0700, true);
try {
    putenv('APP_ENV=development');
    putenv('APP_HTTPS');
    putenv('COREVIA_TRUSTED_PROXIES');
    foreach (
        [
            'HTTP://Example.test:80/' => 'http://example.test',
            'https://Example.test:443' => 'https://example.test',
            'https://example.test:8443' => 'https://example.test:8443',
            'http://[0:0:0:0:0:0:0:1]:8081' => 'http://[::1]:8081'
        ]
        as $in => $out
    ) {
        check(WebOrigin::canonical($in) === $out);
    }
    foreach (
        [
            'http://example.test:0',
            'http://[not-ip]',
            'http://user:secret@example.test',
            'http://example.test/path',
            'http://example.test?secret=x',
            "https://example.test\n",
            'https://example.test\\evil',
            'null',
            '//example.test'
        ]
        as $url
    ) {
        rejects(fn() => WebOrigin::canonical($url));
    }
    check(
        WebOrigin::parse('https://example.test/form?next=/admin', true) === 'https://example.test'
    );
    check(WebOrigin::forServe('127.0.0.1', 8097) === 'http://127.0.0.1:8097');
    check(WebOrigin::forServe('::1', 8097) === 'http://[::1]:8097');
    check(WebOrigin::forServe('0.0.0.0', 8097) === 'http://127.0.0.1:8097');
    check(
        WebOrigin::forServe('127.0.0.1', 8097, 'https://portal.example.test') ===
            'https://portal.example.test'
    );
    rejects(fn() => WebOrigin::forServe('attacker.example', 8097));
    rejects(fn() => TrustedProxy::configured('*'));
    rejects(fn() => TrustedProxy::configured('0.0.0.0/0'));
    rejects(fn() => TrustedProxy::configured('proxy.example'));
    rejects(fn() => TrustedProxy::configured('10.0.0.0/33'));
    $headers = [
        'host' => 'evil.example',
        'x-forwarded-host' => 'evil.example',
        'x-forwarded-for' => '192.0.2.9, 198.51.100.10, 10.1.1.1',
        'x-forwarded-proto' => 'http, https'
    ];
    $context = TrustedProxy::context(['REMOTE_ADDR' => '203.0.113.3'], $headers, ['10.0.0.0/8']);
    check(
        $context['client_ip'] === '203.0.113.3' &&
            $context['scheme'] === 'http' &&
            !$context['trusted_proxy']
    );
    $context = TrustedProxy::context(['REMOTE_ADDR' => '10.2.2.2'], $headers, ['10.0.0.0/8']);
    check(
        $context['client_ip'] === '198.51.100.10' &&
            $context['scheme'] === 'https' &&
            $context['peer_ip'] === '10.2.2.2'
    );
    check(!isset($context['host']) && !isset($context['origin']));
    check(TrustedProxy::contains('2001:db8::a', ['2001:db8::/32']));
    check(!TrustedProxy::contains('2001:db9::a', ['2001:db8::/32']));
    $malformed = TrustedProxy::context(
        ['REMOTE_ADDR' => '10.2.2.2'],
        ['x-forwarded-for' => 'bad, 192.0.2.9', 'x-forwarded-proto' => 'javascript'],
        ['10.0.0.0/8']
    );
    check($malformed['client_ip'] === '10.2.2.2' && $malformed['scheme'] === 'http');
    $store = new JsonAuthStore($base . '/identity.json');
    $auth = new AuthService($store, 'http://127.0.0.1:8097');
    $anonymous = $auth->open(
        new Request('GET', '/admin/login', attributes: ['client_ip' => '127.0.0.1'])
    );
    check(
        str_contains($anonymous->cookie(), 'Path=/;') &&
            str_contains($anonymous->cookie(), 'HttpOnly; SameSite=Lax') &&
            !str_contains($anonymous->cookie(), 'Domain=')
    );
    $request = new Request(
        'POST',
        '/admin/login',
        [
            'cookie' => explode(';', $anonymous->cookie())[0],
            'content-type' => 'application/json',
            'origin' => 'http://127.0.0.1:8097',
            'x-csrf-token' => $anonymous->csrf
        ],
        '{}',
        attributes: ['client_ip' => '127.0.0.1']
    );
    $auth->verify($request, $anonymous);
    check(true);
    $referer = new Request(
        'POST',
        '/admin/login',
        [
            'content-type' => 'application/json',
            'referer' => 'http://127.0.0.1:8097/admin/login?next=dashboard',
            'x-csrf-token' => $anonymous->csrf
        ],
        '{}'
    );
    $auth->verify($referer, $anonymous);
    check(true);
    foreach (
        ['http://localhost:8097', 'http://127.0.0.1:8098', 'https://evil.test', 'null']
        as $origin
    ) {
        rejects(
            fn() => $auth->verify(
                new Request(
                    'POST',
                    '/admin/login',
                    [
                        'content-type' => 'application/json',
                        'origin' => $origin,
                        'x-csrf-token' => $anonymous->csrf
                    ],
                    '{}'
                ),
                $anonymous
            )
        );
    }
    rejects(
        fn() => $auth->verify(
            new Request(
                'POST',
                '/admin/login',
                ['origin' => $auth->origin, 'content-type' => 'application/json'],
                '{}'
            ),
            $anonymous
        )
    );
    $error = (new SessionMiddleware($auth))->process(
        new Request('POST', '/admin/login'),
        fn() => Response::html('private')
    );
    check(
        $error->status === 419 &&
            str_contains($error->body, 'href="/admin/login"') &&
            !str_contains($error->body, 'href="/login"')
    );
    check($error->headers['Cache-Control'] === 'no-store');
    $secure = new AuthService($store, 'https://portal.example.test');
    check(
        $secure->cookieName === '__Host-corevia_auth' &&
            str_ends_with($secure->cookie('sample', 60), '; Secure')
    );
    putenv('APP_DEBUG=true');
    check(
        !ErrorPage::debugAllowed(
            new Request(
                'GET',
                '/',
                attributes: [
                    'client_ip' => '127.0.0.1',
                    'peer_ip' => '10.1.1.1',
                    'trusted_proxy' => true
                ]
            )
        )
    );
    check(
        !ErrorPage::debugAllowed(
            new Request(
                'GET',
                '/',
                attributes: [
                    'client_ip' => '127.0.0.1',
                    'peer_ip' => '127.0.0.1',
                    'trusted_proxy' => true
                ]
            )
        )
    );
    putenv('APP_ENV=production');
    rejects(fn() => new AuthService($store, 'http://portal.example.test'));
    echo json_encode([
        'passed' => true,
        'checks' => $checks,
        'scope' => 'origins, csrf, cookie flags, trusted proxy boundaries, debug privacy'
    ]) . "\n";
} finally {
    foreach (
        [
            'APP_ENV' => $environment,
            'APP_DEBUG' => $debug,
            'APP_HTTPS' => $tls,
            'COREVIA_TRUSTED_PROXIES' => $trusted
        ]
        as $name => $value
    ) {
        putenv($value === false ? $name : $name . '=' . $value);
    }
}
