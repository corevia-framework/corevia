<?php

declare(strict_types=1);

namespace Corevia\Core;

/** Forward-only structured control flow; old linear flows have no control metadata. */
final class FlowGraph
{
    public static function target(Flow $flow, string $name): int
    {
        return $name === '@end'
            ? count($flow->steps)
            : $flow->labels[$name] ??
                    throw new \InvalidArgumentException('Unknown flow target: ' . $name);
    }

    public static function errors(Flow $flow): array
    {
        if ($flow->controls === [] && $flow->labels === []) {
            return [];
        }
        $errors = [];
        $count = count($flow->steps);
        $branches = [];
        $names = [];
        $error = static function (int $step, string $code, string $message) use (&$errors): void {
            $errors[] = [
                'step' => $step,
                'code' => $code,
                'message' => $message,
                'remediation' =>
                    'Use unique labels and forward targets within structured branch/merge boundaries.'
            ];
        };
        if (!array_is_list($flow->steps)) {
            $error(-1, 'INVALID_GRAPH', 'Flow steps must be an ordered list.');
            return $errors;
        }
        foreach ($flow->labels as $name => $index) {
            if (
                !is_string($name) ||
                !preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,63}$/D', $name) ||
                !is_int($index) ||
                $index < 0 ||
                $index > $count
            ) {
                $error(-1, 'INVALID_LABEL', 'Declare bounded labels at valid step positions.');
            }
        }
        if ($errors !== []) {
            return $errors;
        }
        foreach ($flow->controls as $index => $control) {
            if (
                !is_int($index) ||
                !isset($flow->steps[$index]) ||
                !is_array($control) ||
                !in_array($control['kind'] ?? null, ['branch', 'jump', 'end'], true)
            ) {
                $error(
                    is_int($index) ? $index : -1,
                    'INVALID_CONTROL',
                    'Invalid control declaration.'
                );
                continue;
            }
            $step = $flow->steps[$index];
            $kind = $control['kind'];
            $allowed = match ($kind) {
                'branch' => ['kind', 'name', 'yes', 'no', 'merge', 'version'],
                'jump' => ['kind', 'target'],
                default => ['kind']
            };
            if (array_diff(array_keys($control), $allowed)) {
                $error($index, 'INVALID_CONTROL', 'Control metadata contains unsupported fields.');
            }
            if (!($step instanceof Step) || $step->action !== '@' . $kind) {
                $error($index, 'INVALID_CONTROL', 'Control metadata must match its step.');
                continue;
            }
            if (
                !$step->isCritical ||
                $step->retries !== 0 ||
                $step->delayMs !== 0 ||
                $step->timeoutMs !== 0 ||
                $step->parallelActions !== [] ||
                $step->checkpoint !== null ||
                $step->compensation !== null ||
                $step->outputKeys !== [] ||
                ($kind !== 'branch' && $step->condition !== null)
            ) {
                $error(
                    $index,
                    'INVALID_CONTROL_POLICY',
                    'Control steps do not run action retries, compensation, outputs or deadlines.'
                );
            }
            if ($kind === 'end') {
                continue;
            }
            $targets = $kind === 'branch' ? ['yes', 'no', 'merge'] : ['target'];
            $resolved = [];
            foreach ($targets as $key) {
                $value = $control[$key] ?? null;
                if (
                    !is_string($value) ||
                    ($value !== '@end' && !array_key_exists($value, $flow->labels))
                ) {
                    $error($index, 'INVALID_TARGET', 'Unresolved ' . $key . ' target.');
                    continue;
                }
                $target = self::target($flow, $value);
                $resolved[$key] = $target;
                if ($target <= $index) {
                    $error($index, 'FLOW_CYCLE', 'Control targets must move forward.');
                }
            }
            if ($kind === 'branch') {
                if (
                    !is_string($control['name'] ?? null) ||
                    !preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,63}$/D', $control['name']) ||
                    isset($names[$control['name']]) ||
                    !is_string($control['version'] ?? null) ||
                    !preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $control['version'])
                ) {
                    $error($index, 'INVALID_BRANCH', 'Branch name/version metadata is invalid.');
                }
                if (is_string($control['name'] ?? null)) {
                    $names[$control['name']] = true;
                }
                if ($step->condition === null) {
                    $error(
                        $index,
                        'INVALID_CONDITION',
                        'Branch requires a pure boolean predicate.'
                    );
                }
                if (count($resolved) === 3) {
                    $early = min($resolved['yes'], $resolved['no']);
                    $late = max($resolved['yes'], $resolved['no']);
                    if (
                        $early !== $index + 1 ||
                        $resolved['merge'] < $late ||
                        $resolved['yes'] === $resolved['no']
                    ) {
                        $error(
                            $index,
                            'INVALID_BRANCH',
                            'Branches must start immediately after their decision, differ and converge at or after both targets.'
                        );
                    }
                    $branches[$index] = [
                        'early' => $early,
                        'late' => $late,
                        'merge' => $resolved['merge']
                    ];
                }
            }
        }
        if ($errors !== []) {
            return $errors;
        }
        foreach ($branches as $outer => $bounds) {
            foreach ($branches as $inner => $nested) {
                if ($inner <= $outer || $inner >= $bounds['merge']) {
                    continue;
                }
                $boundary = $inner < $bounds['late'] ? $bounds['late'] : $bounds['merge'];
                if ($nested['merge'] > $boundary) {
                    $error(
                        $inner,
                        'BRANCH_OVERLAP',
                        'Nested branch crosses an enclosing branch boundary.'
                    );
                }
            }
            foreach ($flow->controls as $index => $control) {
                if ($index <= $outer || $index >= $bounds['merge'] || $control['kind'] !== 'jump') {
                    continue;
                }
                $boundary = $index < $bounds['late'] ? $bounds['late'] : $bounds['merge'];
                $target = self::target($flow, $control['target']);
                if ($target > $boundary && $target !== $bounds['merge'] && $target !== $count) {
                    $error($index, 'BRANCH_ESCAPE', 'Jump enters another branch body.');
                }
            }
        }
        if ($errors !== []) {
            return $errors;
        }
        // Explore both predicate outcomes without evaluating application code.
        $seen = [];
        $pending = [0];
        while ($pending !== []) {
            $index = array_pop($pending);
            if ($index === $count || isset($seen[$index])) {
                continue;
            }
            $seen[$index] = true;
            $control = $flow->controls[$index] ?? null;
            $next =
                $control === null
                    ? [$index + 1]
                    : match ($control['kind']) {
                        'branch' => [
                            self::target($flow, $control['yes']),
                            self::target($flow, $control['no'])
                        ],
                        'jump' => [self::target($flow, $control['target'])],
                        default => [$count]
                    };
            foreach ($next as $target) {
                foreach ($branches as $owner => $bounds) {
                    if (
                        $index > $owner &&
                        $index < $bounds['late'] &&
                        $target === $bounds['late']
                    ) {
                        $target = $bounds['merge'];
                    }
                }
                if ($target <= $index) {
                    $error($index, 'FLOW_CYCLE', 'Control graph contains a cycle.');
                    break 2;
                }
                $pending[] = $target;
            }
        }
        foreach (array_keys($flow->steps) as $index) {
            if (!isset($seen[$index])) {
                $error(
                    $index,
                    'UNREACHABLE_STEP',
                    'Remove the unreachable step or correct its branch target.'
                );
            }
        }
        return $errors;
    }

    public static function identity(Flow $flow): array
    {
        $controls = $flow->controls;
        foreach ($controls as $index => &$control) {
            if ($control['kind'] !== 'branch') {
                continue;
            }
            $predicate = $flow->steps[$index]->condition;
            if ($predicate === null) {
                continue;
            }
            $reflection = new \ReflectionFunction($predicate);
            $file = $reflection->getFileName();
            $control['predicate'] = [
                'name' => $reflection->getName(),
                'source' => $file !== false && is_file($file) ? hash_file('sha256', $file) : null,
                'start' => $reflection->getStartLine(),
                'end' => $reflection->getEndLine()
            ];
        }
        return ['labels' => $flow->labels, 'controls' => $controls];
    }
}
