<?php
declare(strict_types=1);
namespace Corevia\Cli;
use Corevia\Core\{ApplicationFiles, Corevia};
use Corevia\Persistence\GeneratedData;

/** Explicit owning declarations only; no job directory discovery or eager construction. */
final class GeneratedJobs
{
    public static function handlers(Corevia $app, array $existing): array
    {
        $manifest = ApplicationFiles::manifest($app->basePath);
        GeneratedData::bind($app);
        foreach ($manifest['jobs'] as $name => $entry) {
            if (
                !is_string($name) ||
                !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D', $name) ||
                !is_array($entry) ||
                ($entry['idempotent'] ?? null) !== true
            ) {
                throw new \InvalidArgumentException(
                    'Generated shared jobs require bounded names and explicit idempotency.'
                );
            }
            if (isset($entry['module'])) {
                $module =
                    $manifest['modules'][$entry['module']] ??
                    throw new \InvalidArgumentException('Unknown generated job owner.');
                if (($app->registry->health()[$module['id']]['status'] ?? null) !== 'healthy') {
                    continue;
                }
                $prefix =
                    substr($module['class'], 0, (int) strrpos($module['class'], '\\')) . '\\Jobs\\';
                if (!str_starts_with($entry['class'] ?? '', $prefix)) {
                    throw new \InvalidArgumentException(
                        'Job class must belong to its declared module.'
                    );
                }
            }
            if (isset($existing[$name])) {
                throw new \LogicException('Duplicate queue handler: ' . $name);
            }
            $class = ApplicationFiles::applicationClass($app->basePath, $entry['class'] ?? '');
            if (
                !method_exists($class, '__invoke') ||
                !(new \ReflectionMethod($class, '__invoke'))->isPublic()
            ) {
                throw new \InvalidArgumentException('Generated jobs must be publicly invokable.');
            }
            $existing[$name] = static fn(...$arguments) => $app->container->get($class)(
                ...$arguments
            );
        }
        return $existing;
    }
}
