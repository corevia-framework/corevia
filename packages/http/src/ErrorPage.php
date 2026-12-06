<?php
declare(strict_types=1);
namespace Corevia\Http;

use Corevia\Core\{ConfigRepository, ExceptionIdentity};

/** HTML diagnostics are opt-in, local-development only; API/CVP envelopes stay separate. */
final class ErrorPage
{
    public static function wantsHtml(Request $request): bool
    {
        foreach (['/api', '/auth', '/cvp', '/checkout', '/health'] as $prefix) {
            if ($request->path === $prefix || str_starts_with($request->path, $prefix . '/')) {
                return false;
            }
        }
        if ($request->path === '/admin/api' || str_starts_with($request->path, '/admin/api/')) {
            return false;
        }
        $html = false;
        foreach (explode(',', strtolower($request->header('accept'))) as $item) {
            $parts = array_map('trim', explode(';', $item));
            $type = array_shift($parts);
            $quality = 1.0;
            foreach ($parts as $part) {
                if (str_starts_with($part, 'q=')) {
                    $value = substr($part, 2);
                    $quality = is_numeric($value) ? (float) $value : 0.0;
                }
            }
            if ($quality <= 0 || $quality > 1) {
                continue;
            }
            if ($type === 'application/json' || str_ends_with($type, '+json')) {
                return false;
            }
            if ($type === 'text/html') {
                $html = true;
            }
        }
        $contentType = strtolower(trim(explode(';', $request->header('content-type'))[0]));
        return $html &&
            $contentType !== 'application/json' &&
            !str_ends_with($contentType, '+json') &&
            strtolower($request->header('x-requested-with')) !== 'xmlhttprequest';
    }

    public static function debugAllowed(Request $request, ?ConfigRepository $config = null): bool
    {
        $environment = strtolower(getenv('APP_ENV') ?: 'development');
        if (!in_array($environment, ['development', 'local', 'testing', 'test'], true)) {
            return false;
        }
        $flag = getenv('APP_DEBUG');
        $enabled =
            $flag === false
                ? $config?->get('app.debug', false) === true
                : in_array(strtolower($flag), ['true', '1'], true);
        return $enabled &&
            !($request->attributes['trusted_proxy'] ?? false) &&
            in_array(
                $request->attributes['peer_ip'] ?? ($request->attributes['client_ip'] ?? ''),
                ['127.0.0.1', '::1'],
                true
            ) &&
            in_array($request->attributes['client_ip'] ?? '', ['127.0.0.1', '::1'], true);
    }

    /** Minimal request metadata for failures before body parsing/application bootstrap. */
    public static function fromGlobals(): Request
    {
        $headers = [];
        foreach (
            [
                'HTTP_ACCEPT' => 'accept',
                'CONTENT_TYPE' => 'content-type',
                'HTTP_X_REQUESTED_WITH' => 'x-requested-with',
                'HTTP_X_REQUEST_ID' => 'x-request-id'
            ]
            as $key => $name
        ) {
            if (is_string($_SERVER[$key] ?? null)) {
                $headers[$name] = $_SERVER[$key];
            }
        }
        try {
            $context = TrustedProxy::context($_SERVER, $headers);
        } catch (\Throwable) {
            $context = [
                'peer_ip' => $_SERVER['REMOTE_ADDR'] ?? '',
                'client_ip' => '',
                'trusted_proxy' => true
            ];
        }
        $uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
        return new Request(
            is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET',
            parse_url($uri, PHP_URL_PATH) ?: '/',
            $headers,
            attributes: $context
        );
    }

    public static function reference(string $candidate = ''): string
    {
        return preg_match('/^[A-Za-z0-9_.:-]{1,128}$/D', $candidate)
            ? $candidate
            : bin2hex(random_bytes(16));
    }

    public static function render(
        int $status,
        Request $request,
        string $reference = '',
        ?\Throwable $error = null,
        ?ConfigRepository $config = null,
        string $basePath = ''
    ): Response {
        $reference = self::reference($reference);
        [$title, $description] = match ($status) {
            400 => [
                'Check your request',
                'The request could not be understood. Please check the information and try again.'
            ],
            403 => ['Access denied', 'You do not have permission to open this page.'],
            404 => ['Page not found', 'This page may have moved, or the address may be incorrect.'],
            405 => ['Method not allowed', 'This page does not support that request method.'],
            409 => [
                'Request conflict',
                'The request conflicts with the current application state.'
            ],
            413 => ['Request too large', 'Reduce the size of the request and try again.'],
            419 => ['Session expired', 'Reload the page and try again.'],
            429 => ['Please slow down', 'Too many requests were received. Please try again later.'],
            503 => [
                'Temporarily unavailable',
                'The application is temporarily unavailable. Please try again shortly.'
            ],
            default => [
                'Something went wrong',
                'We could not complete your request. Please try again shortly.'
            ]
        };
        $debug = $status >= 500 && $error !== null && self::debugAllowed($request, $config);
        $e = static fn(string $value): string => htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
        $details = '';
        if ($debug) {
            $frames = [
                [
                    'file' => $error->getFile(),
                    'line' => $error->getLine(),
                    'class' => '',
                    'function' => 'throw ' . ExceptionIdentity::name($error)
                ]
            ];
            $frames = [...$frames, ...array_slice($error->getTrace(), 0, 29)];
            $rows = '';
            foreach ($frames as $index => $frame) {
                $file = self::relative((string) ($frame['file'] ?? '[internal]'), $basePath);
                $call =
                    (string) ($frame['class'] ?? '') .
                    (string) ($frame['type'] ?? '') .
                    (string) ($frame['function'] ?? '');
                // Anonymous class names can contain their absolute source path.
                if (str_contains($call, '@anonymous')) {
                    $call = 'anonymous callback';
                } elseif (str_contains($call, '{closure')) {
                    $call = 'closure';
                }
                $rows .=
                    '<tr><td>' .
                    $index .
                    '</td><td><code>' .
                    $e($file) .
                    ':' .
                    (int) ($frame['line'] ?? 0) .
                    '</code></td><td><code>' .
                    $e($call) .
                    '</code></td></tr>';
            }
            $details =
                '<section aria-labelledby="diagnostics"><h2 id="diagnostics">Development diagnostics</h2>' .
                '<p class="notice">Local debug mode is enabled. Diagnostic responses are never cached.</p>' .
                '<h3>' .
                $e(ExceptionIdentity::name($error)) .
                '</h3><pre>' .
                $e(self::message($error->getMessage(), $basePath)) .
                '</pre>' .
                '<p><strong>Request:</strong> <code>' .
                $e(substr($request->method . ' ' . $request->path, 0, 512)) .
                '</code></p>' .
                '<h3>Stack trace</h3><div class="table"><table><thead><tr><th>Frame</th><th>Source</th><th>Call</th></tr></thead><tbody>' .
                $rows .
                '</tbody></table></div>' .
                '<p>Arguments, request bodies, headers, cookies, environment variables and source contents are intentionally omitted.</p></section>';
        }
        $nonce = base64_encode(random_bytes(18));
        $css =
            ':root{color-scheme:light dark;--bg:#f1f5f9;--surface:#fff;--text:#0f172a;--muted:#475569;--accent:#0f766e}@media(prefers-color-scheme:dark){:root{--bg:#020617;--surface:#0f172a;--text:#f1f5f9;--muted:#cbd5e1;--accent:#5eead4}}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font:16px/1.6 system-ui,sans-serif}main{max-width:68rem;margin:8vh auto;padding:2rem}article,section{background:var(--surface);padding:clamp(1rem,4vw,3rem);border:1px solid #64748b;border-radius:1rem;margin-bottom:1rem}.brand{font-weight:700;color:var(--accent);letter-spacing:.08em}.badge{font-size:3.5rem;font-weight:800;line-height:1}h1{font-size:clamp(1.8rem,4vw,2.6rem);line-height:1.2}h2{margin-top:0}p{max-width:65ch}.muted{color:var(--muted)}a{color:var(--accent);font-weight:600}a:focus-visible{outline:3px solid currentColor;outline-offset:4px}pre{white-space:pre-wrap;overflow-wrap:anywhere;border-left:4px solid var(--accent);padding:1rem;background:var(--bg)}code{font-family:ui-monospace,monospace;overflow-wrap:anywhere}.table{overflow:auto}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:.6rem;border-bottom:1px solid #64748b}.notice{border-left:4px solid var(--accent);padding-left:1rem}@media(max-width:600px){main{padding:.75rem;margin:2vh auto}}';
        $html =
            '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow"><title>' .
            $status .
            ' - ' .
            $e($title) .
            ' | Corevia</title><style nonce="' .
            $e($nonce) .
            '">' .
            $css .
            '</style></head>' .
            '<body><main><article aria-labelledby="error-title"><p class="brand">COREVIA</p><p class="badge">' .
            $status .
            '</p><h1 id="error-title">' .
            $e($title) .
            '</h1>' .
            '<p class="muted">' .
            $e($description) .
            '</p><p><a href="/">Return to home</a></p><p class="muted">Error reference: <code>' .
            $e($reference) .
            '</code></p></article>' .
            $details .
            '</main></body></html>';
        return Response::html($html, $status)->withHeaders([
            'Cache-Control' => 'no-store',
            'Vary' => 'Accept',
            'X-Request-Id' => $reference,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; style-src 'nonce-$nonce'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'"
        ]);
    }

    private static function relative(string $file, string $base): string
    {
        $file = str_replace('\\', '/', $file);
        $base = rtrim(str_replace('\\', '/', realpath($base) ?: $base), '/');
        return $base !== '' && str_starts_with($file, $base . '/')
            ? substr($file, strlen($base) + 1)
            : basename($file);
    }

    private static function message(string $message, string $base): string
    {
        if (
            preg_match(
                '/password|passwd|secret|token|authorization|cookie|session|credential|api[_ -]?key|sqlstate|bearer|:\/\/|private.key/i',
                str_ireplace('unexpected token', 'unexpected symbol', $message)
            )
        ) {
            return '[Message withheld because it may contain sensitive information.]';
        }
        if ($base !== '') {
            $message = str_replace([$base, str_replace('\\', '/', $base)], '[app]', $message);
        }
        // Mask other absolute filesystem paths without reading any source file.
        $message = preg_replace(
            '~(?:[A-Za-z]:[\\\\/]|/)(?:[^\\s<>]+[\\\\/])+[^\\s<>]*~',
            '[path]',
            $message
        );
        return substr($message ?? '', 0, 2048);
    }
}
