<?php
declare(strict_types=1);
namespace Corevia\Persistence;
use Corevia\Core\Corevia;

/** Lazy application data connection shared by generated services; no connection at boot. */
final class GeneratedData
{
    public static function bind(Corevia $app): void
    {
        if ($app->container->has(SqlConnection::class)) {
            return;
        }
        $app->container->singleton(SqlConnection::class, static function () use (
            $app
        ): SqlConnection {
            $settings = $app->config->get('database', []);
            $name = $settings['default'] ?? 'sqlite';
            if (($settings['connections'][$name]['driver'] ?? '') === 'json') {
                $name = 'sqlite';
            }
            if ($app->container->has(DatabaseManager::class)) {
                $manager = $app->container->get(DatabaseManager::class);
            } else {
                $manager = new DatabaseManager($settings);
                $app->container->set(DatabaseManager::class, $manager);
                $app->onShutdown(static fn() => $manager->disconnect());
            }
            return $manager->sql($name);
        });
    }
}
