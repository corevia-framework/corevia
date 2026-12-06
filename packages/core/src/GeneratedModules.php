<?php

declare(strict_types=1);

namespace Corevia\Core;

final class GeneratedModules
{
    public static function register(Corevia $app): void
    {
        if (!is_file($app->basePath . '/config/scaffolds.json')) {
            return; // Pure in-memory/legacy applications need no filesystem root.
        }
        $entries = ApplicationFiles::manifest($app->basePath)['modules'];
        uasort(
            $entries,
            static fn(array $a, array $b): int => [$a['priority'] ?? 0, $a['id'] ?? ''] <=> [
                $b['priority'] ?? 0,
                $b['id'] ?? ''
            ]
        );
        $definitions = [];
        $errors = [];
        foreach ($entries as $key => $entry) {
            if (
                !is_string($key) ||
                !preg_match('/^[A-Z][A-Za-z0-9]{0,79}$/D', $key) ||
                !is_array($entry)
            ) {
                throw new \InvalidArgumentException('Invalid generated module catalog entry.');
            }
            $id = $entry['id'] ?? strtolower($key);
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_.-]{0,79}$/D', $id)) {
                throw new \InvalidArgumentException('Invalid module ID in application manifest.');
            }
            if (isset($definitions[$id])) {
                throw new \InvalidArgumentException('Duplicate generated module ID: ' . $id);
            }
            try {
                $class = ApplicationFiles::applicationClass($app->basePath, $entry['class'] ?? '');
                $file = ApplicationFiles::path($app->basePath, $entry['manifest'] ?? '', true);
                $data = ApplicationFiles::json($file);
                if (($data['id'] ?? null) !== $id || !is_array($data['dependencies'] ?? null)) {
                    throw new \InvalidArgumentException(
                        'Module ID/dependencies disagree with declaration.'
                    );
                }
                foreach ($data['dependencies'] as $dependency) {
                    if (
                        !is_string($dependency) ||
                        !preg_match('/^[a-z][a-z0-9_.-]{0,79}$/D', $dependency)
                    ) {
                        throw new \InvalidArgumentException('Invalid module dependency.');
                    }
                }
                $definitions[$id] = [
                    'entry' => $entry,
                    'class' => $class,
                    'dependencies' => $data['dependencies']
                ];
            } catch (\Throwable $error) {
                $definitions[$id] = ['entry' => $entry, 'dependencies' => []];
                $errors[$id] = $error->getMessage();
            }
        }
        $existing = $app->registry->health();
        $disabled = array_filter(explode(',', getenv('COREVIA_DISABLED_MODULES') ?: ''));
        $profile = $app->runtimeProfile()?->name;
        foreach ($definitions as $id => $definition) {
            foreach ($definition['dependencies'] as $dependency) {
                $dependencyEntry = $definitions[$dependency]['entry'] ?? null;
                if (
                    ($existing[$dependency]['status'] ?? null) === 'disabled' ||
                    in_array($dependency, $disabled, true) ||
                    ($dependencyEntry !== null &&
                        (($dependencyEntry['enabled'] ?? true) !== true ||
                            ($profile !== null &&
                                !in_array(
                                    $profile,
                                    $dependencyEntry['profiles'] ?? ['web', 'api', 'full'],
                                    true
                                ))))
                ) {
                    $errors[$id] = 'Disabled or profile-excluded module dependency: ' . $dependency;
                }
            }
        }
        $visit = function (string $id, array $stack = []) use (
            &$visit,
            &$errors,
            $definitions,
            $existing
        ): void {
            if (isset($existing[$id]) || isset($errors[$id])) {
                return;
            }
            if (!isset($definitions[$id])) {
                throw new \LogicException('Missing generated module dependency: ' . $id);
            }
            if (in_array($id, $stack, true)) {
                foreach ([...$stack, $id] as $cycle) {
                    $errors[$cycle] =
                        'Module dependency cycle: ' . implode(' -> ', [...$stack, $id]);
                }
                return;
            }
            foreach ($definitions[$id]['dependencies'] as $dependency) {
                try {
                    $visit($dependency, [...$stack, $id]);
                } catch (\LogicException $error) {
                    $errors[$id] = $error->getMessage();
                }
            }
        };
        foreach (array_keys($definitions) as $id) {
            $visit($id);
        }
        $disabled = array_filter(explode(',', getenv('COREVIA_DISABLED_MODULES') ?: ''));
        foreach ($definitions as $id => $definition) {
            $entry = $definition['entry'];
            $profile = $app->runtimeProfile()?->name;
            if (
                $profile !== null &&
                !in_array($profile, $entry['profiles'] ?? ['web', 'api', 'full'], true)
            ) {
                continue;
            }
            if (isset($existing[$id])) {
                if ($app->registry->moduleClass($id) !== ($definition['class'] ?? null)) {
                    $app->registry->add(
                        new RejectedModule(
                            'generated-conflict-' . $id,
                            'Generated module conflicts with explicit module: ' . $id
                        )
                    );
                }
                continue; // Explicit registration/disable always wins.
            }
            $app->registry->priority($id, $entry['priority'] ?? 0);
            $enabled = ($entry['enabled'] ?? true) === true && !in_array($id, $disabled, true);
            if (!$enabled) {
                // Disabled modules are not autoloaded/executed.
                $app->registry->add(new RejectedModule($id, 'Module disabled.'), false);
                continue;
            }
            try {
                if (isset($errors[$id])) {
                    throw new \LogicException($errors[$id]);
                }
                $module = $app->container->get($definition['class']);
                if (
                    !($module instanceof Module) ||
                    $module->name() !== $id ||
                    $module->dependencies() !== $definition['dependencies']
                ) {
                    throw new \LogicException(
                        'Generated module class does not match its declaration.'
                    );
                }
                $app->registry->add($module);
            } catch (\Throwable $error) {
                $app->registry->add(new RejectedModule($id, $error->getMessage()));
            }
        }
    }
}
