<?php

declare(strict_types=1);

use Corevia\Core\ActionResult;
use Corevia\Http\{Request, Response, ErrorPage};
use Corevia\Protocol\Protocol;

// Framework rendering controls diagnostics; native PHP output must never leak secrets.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('zend.exception_ignore_args', '1');

// Explicit static allowlist keeps storage, source files and credentials inaccessible.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$assets = [
    'app.css',
    'app.js',
    'icon.svg',
    'auth.css',
    'auth.js',
    'auth.js.LEGAL.txt',
    'auth-LICENSES.txt',
    'auth-account.js',
    'auth-presentation.js',
    'ai.css',
    'ai.js',
    'corevia-ai.js'
];
if (
    in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true) &&
    ($path === '/demo.html' ||
        $path === '/corevia-client.js' ||
        (is_string($path) &&
            str_starts_with($path, '/assets/') &&
            in_array(substr($path, 8), $assets, true)))
) {
    $file =
        $path === '/corevia-client.js' ? dirname(__DIR__) . '/sdk/js/index.js' : __DIR__ . $path;
    if (!is_file($file) || is_link($file)) {
        http_response_code(404);
        return;
    }
    $type = match (pathinfo($file, PATHINFO_EXTENSION)) {
        'css' => 'text/css',
        'js' => 'text/javascript',
        'svg' => 'image/svg+xml',
        'txt' => 'text/plain',
        default => 'text/html'
    };
    header('Content-Type: ' . $type . '; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        readfile($file);
    }
    return;
}
require_once dirname(__DIR__) . '/autoload.php';
$errorBufferLevel = ob_get_level();
ob_start();
try {
    $bootstrap = require dirname(__DIR__) .
        (getenv('COREVIA_PROFILE') || getenv('COREVIA_BUILD_ARTIFACT')
            ? '/config/runtime.php'
            : (in_array($path, ['/checkout', '/cvp', '/health'], true)
                ? '/config/bootstrap.php'
                : '/config/web.php'));
    $runtime = $bootstrap(dirname(__DIR__));
    if (!isset($runtime['router'])) {
        throw new LogicException('The selected profile has no HTTP adapter.');
    }
    $response = $runtime['router']->dispatch(Request::fromGlobals());
    if ($response->status >= 500) {
        while (ob_get_level() > $errorBufferLevel) {
            ob_end_clean();
        }
        ob_start();
    }
    if ($response->body instanceof \Closure) {
        while (ob_get_level() > $errorBufferLevel) {
            ob_end_clean();
        }
    }
    $response->send();
} catch (LengthException) {
    while (ob_get_level() > $errorBufferLevel) {
        ob_end_clean();
    }
    ob_start();
    $request = ErrorPage::fromGlobals();
    if (ErrorPage::wantsHtml($request)) {
        ErrorPage::render(413, $request, basePath: dirname(__DIR__))->send();
    } else {
        (new Response(
            Protocol::response(
                'invalid',
                ActionResult::failure('PAYLOAD_TOO_LARGE', 'Request too large.')
            ),
            413
        ))->send();
    }
} catch (Throwable $exception) {
    while (ob_get_level() > $errorBufferLevel) {
        ob_end_clean();
    }
    ob_start();
    $request = ErrorPage::fromGlobals();
    $reference = ErrorPage::reference($request->header('x-request-id'));
    error_log(
        'Corevia bootstrap failed reference=' .
            $reference .
            ' exception=' .
            \Corevia\Core\ExceptionIdentity::name($exception)
    );
    if (ErrorPage::wantsHtml($request)) {
        ErrorPage::render(
            500,
            $request,
            $reference,
            $exception,
            $runtime['app']->config ?? null,
            dirname(__DIR__)
        )->send();
    } else {
        (new Response(
            Protocol::response(
                'invalid',
                ActionResult::failure('INTERNAL_ERROR', 'Runtime unavailable.')
            ),
            500
        ))->send();
    }
} finally {
    if (isset($runtime)) {
        try {
            $runtime['app']->shutdown();
        } catch (Throwable $cleanup) {
            error_log(
                'Corevia shutdown failed: ' . \Corevia\Core\ExceptionIdentity::name($cleanup)
            );
        }
    }
    while (ob_get_level() > $errorBufferLevel) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
            ob_end_clean();
        } else {
            ob_end_flush();
        }
    }
}
