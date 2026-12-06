<?php
declare(strict_types=1);
namespace CoreviaV402Errors;
require dirname(__DIR__, 2) . '/autoload.php';
use Corevia\Core\{Corevia, ConfigRepository, MemoryRunStore};
use Corevia\Http\{ErrorPage, Request, Router};
function check(bool $value): void
{
    if (!$value) {
        throw new \RuntimeException('Error page acceptance failed.');
    }
}
$env = getenv('APP_ENV');
$debug = getenv('APP_DEBUG');
try {
    $config = new ConfigRepository(['app' => ['debug' => true]]);
    $request = new Request(
        'GET',
        '/broken',
        ['accept' => 'text/html'],
        attributes: ['client_ip' => '127.0.0.1']
    );
    putenv('APP_ENV=production');
    putenv('APP_DEBUG=true');
    $error = new \RuntimeException('password=never-show-this');
    $page = ErrorPage::render(
        500,
        $request,
        'reference-test',
        $error,
        $config,
        dirname(__DIR__, 2)
    );
    check(
        $page->status === 500 &&
            str_contains($page->body, 'Something went wrong') &&
            !str_contains($page->body, 'never-show-this') &&
            !str_contains($page->body, 'Stack trace')
    );
    putenv('APP_ENV=development');
    $page = ErrorPage::render(
        500,
        $request,
        'reference-test',
        $error,
        $config,
        dirname(__DIR__, 2)
    );
    check(
        str_contains($page->body, 'Development diagnostics') &&
            str_contains($page->body, 'Stack trace') &&
            !str_contains($page->body, 'never-show-this')
    );
    check(
        !str_contains($page->body, dirname(__DIR__, 2)) &&
            str_contains($page->body, 'tests/v402/errors.php')
    );
    $escaped = ErrorPage::render(
        500,
        $request,
        '"><script>alert(1)</script>',
        new \RuntimeException('<script>alert(1)</script>'),
        $config,
        dirname(__DIR__, 2)
    );
    check(
        !str_contains($escaped->body, '<script>') && str_contains($escaped->body, '&lt;script&gt;')
    );
    check(
        $page->headers['Cache-Control'] === 'no-store' &&
            str_contains($page->headers['Content-Security-Policy'], "style-src 'nonce-")
    );
    check(!ErrorPage::debugAllowed($request->withAttribute('client_ip', '203.0.113.10'), $config));
    putenv('APP_ENV=staging');
    check(!ErrorPage::debugAllowed($request, $config));
    putenv('APP_ENV=development');
    putenv('APP_DEBUG=false');
    check(!ErrorPage::debugAllowed($request, $config));
    putenv('APP_DEBUG');
    check(ErrorPage::debugAllowed($request, $config));
    foreach (
        ['/cvp', '/checkout', '/health', '/auth/login', '/api/products', '/admin/api/users']
        as $path
    ) {
        check(!ErrorPage::wantsHtml(new Request('GET', $path, ['accept' => 'text/html'])));
    }
    check(
        !ErrorPage::wantsHtml(
            new Request('GET', '/broken', ['accept' => 'application/json,text/html'])
        )
    );
    check(
        !ErrorPage::wantsHtml(
            new Request('GET', '/broken', ['accept' => 'application/problem+json,text/html'])
        )
    );
    check(!ErrorPage::wantsHtml(new Request('GET', '/broken', ['accept' => 'text/html;q=0,*/*'])));
    check(
        ErrorPage::wantsHtml(
            new Request('GET', '/broken', ['accept' => 'application/json;q=0,text/html'])
        )
    );
    $app = Corevia::create(dirname(__DIR__, 2), new MemoryRunStore(), config: $config);
    $app->boot();
    $router = new Router($app);
    $router->get('/broken', static function (): never {
        throw new \RuntimeException('Safe developer explanation');
    });
    $response = $router->dispatch($request);
    check(
        $response->status === 500 &&
            is_string($response->body) &&
            str_contains($response->body, 'Safe developer explanation')
    );
    check(
        !str_contains($response->body, dirname(__DIR__, 2)) &&
            !str_contains($response->body, str_replace('\\\\', '/', dirname(__DIR__, 2)))
    );
    $missing = $router->dispatch(
        new Request(
            'GET',
            '/missing',
            ['accept' => 'text/html'],
            attributes: ['client_ip' => '127.0.0.1']
        )
    );
    check($missing->status === 404 && str_contains($missing->body, 'Page not found'));
    $json = $router->dispatch(
        new Request(
            'GET',
            '/broken',
            ['accept' => 'application/json'],
            attributes: ['client_ip' => '127.0.0.1']
        )
    );
    check(
        $json->status === 500 &&
            is_array($json->body) &&
            !str_contains(json_encode($json->body), 'Safe developer explanation')
    );
    $legacy = $router->dispatch(new Request('GET', '/missing'));
    check(
        $legacy->status === 404 &&
            is_array($legacy->body) &&
            ($legacy->body['cvp'] ?? null) === \Corevia\Protocol\Protocol::VERSION
    );
    $app->shutdown();
    echo "PASS production/debug error pages, local opt-in gating, escaping, secret/path redaction, security headers, browser routing and unchanged JSON/CVP errors\n";
} finally {
    putenv($env === false ? 'APP_ENV' : 'APP_ENV=' . $env);
    putenv($debug === false ? 'APP_DEBUG' : 'APP_DEBUG=' . $debug);
}
