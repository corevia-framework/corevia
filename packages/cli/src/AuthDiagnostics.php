<?php
declare(strict_types=1);
namespace Corevia\Cli;
use Corevia\Core\{ApplicationFiles, ConfigRepository};
use Corevia\Http\{WebOrigin, TrustedProxy};

/** Read-only, redacted auth configuration checks; never opens an identity database. */
final class AuthDiagnostics
{
    public static function inspect(string $base): array
    {
        $settings = [];
        $installed = is_file($base . '/config/auth.php');
        $env = getenv('APP_URL');
        $explicit = is_string($env) && $env !== '';
        $url = null;
        $messages = [];
        $ok = true;
        $origin = null;
        $configurationRead = false;
        try {
            $settings = $installed ? ConfigRepository::applicationFile($base, 'auth.php') : [];
            $installed =
                $settings !== [] || isset(ApplicationFiles::manifest($base)['routes']['admin']);
            $configurationRead = true;
            $url = $settings['url'] ?? ($explicit ? $env : null);
            if ($url !== null) {
                if (!is_string($url)) {
                    throw new \InvalidArgumentException('Auth URL must be a string.');
                }
                $origin = WebOrigin::canonical($url);
            }
            if ($explicit) {
                $public = WebOrigin::canonical($env);
                if ($origin !== null && $origin !== $public) {
                    throw new \LogicException(
                        'config/auth.php URL and APP_URL disagree. Align the configured public origin and restart the server.'
                    );
                }
            }
            if (
                $installed &&
                strtolower(getenv('APP_ENV') ?: 'development') === 'production' &&
                ($origin === null || !str_starts_with($origin, 'https://'))
            ) {
                throw new \LogicException(
                    'Production auth requires an explicit HTTPS APP_URL. Configure the public TLS origin and restart workers.'
                );
            }
            $proxies = TrustedProxy::configured();
        } catch (\Throwable $error) {
            $ok = false;
            $proxies = [];
            // Only these validation helpers contribute messages; never print config values.
            $messages[] =
                $configurationRead &&
                ($error instanceof \InvalidArgumentException || $error instanceof \LogicException)
                    ? $error->getMessage()
                    : 'Cannot validate authentication configuration. Inspect the private configuration file without printing credentials.';
        }
        if ($ok && !$explicit) {
            $messages[] =
                'APP_URL is not exported. php corevia serve derives its child origin from the bind arguments; other web servers require an explicit matching APP_URL. .env files are not loaded automatically.';
        }
        return [
            'healthy' => $ok,
            'installed' => $installed,
            'status' => $ok ? ($explicit ? 'ok' : 'warning') : 'error',
            'configured_origin' => $ok ? $origin : null,
            'messages' => $messages,
            'trusted_proxy_count' => count($proxies),
            'csrf' => 'required',
            'cookie' => [
                'path' => '/',
                'domain' => 'host-only',
                'http_only' => true,
                'same_site' => 'Lax',
                'secure' => $origin !== null && str_starts_with($origin, 'https://')
            ]
        ];
    }
}
