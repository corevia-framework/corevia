<?php

declare(strict_types=1);

namespace Corevia\Core;

/** Declaration-only diagnostics: never executes an action, predicate or remote transport. */
final class FlowValidator
{
    public static function inspect(
        Flow $flow,
        array $actions,
        bool $parallelAvailable = false
    ): array {
        if (!array_is_list($flow->steps)) {
            return [
                'flow' => $flow->name,
                'valid' => false,
                'errors' => [
                    [
                        'step' => -1,
                        'code' => 'INVALID_GRAPH',
                        'message' => 'Flow steps must be an ordered list.',
                        'remediation' => 'Use the fluent flow declaration API.'
                    ]
                ]
            ];
        }
        $errors = FlowGraph::errors($flow);
        $error = static function (int $index, string $code, string $message) use (&$errors): void {
            $errors[] = [
                'step' => $index,
                'code' => $code,
                'message' => $message,
                'remediation' => match ($code) {
                    'ACTION_NOT_FOUND' => 'Register the action and declare its module dependency.',
                    'PARALLEL_UNAVAILABLE' => 'Bind a ParallelExecutor or use sequential steps.',
                    'INVALID_POLICY'
                        => 'Use retry 0..100, delay 0..30000ms and deadline 0..300000ms.',
                    default => 'Correct the flow declaration before execution.'
                }
            ];
        };
        foreach ($flow->steps as $index => $step) {
            $index = is_int($index) ? $index : -1;
            if (!($step instanceof Step)) {
                $error($index, 'INVALID_STEP', 'Declare a Step instance.');
                continue;
            }
            if (
                $step->retries < 0 ||
                $step->retries > 100 ||
                $step->delayMs < 0 ||
                $step->delayMs > 30000 ||
                $step->timeoutMs < 0 ||
                $step->timeoutMs > 300000
            ) {
                $error($index, 'INVALID_POLICY', 'Retry/deadline policy exceeds supported bounds.');
            }
            if (count($step->outputKeys) > 128) {
                $error($index, 'INVALID_OUTPUTS', 'Too many output keys.');
            }
            foreach ($step->outputKeys as $key) {
                if (!is_string($key) || $key === '' || strlen($key) > 255) {
                    $error($index, 'INVALID_OUTPUTS', 'Use bounded named output keys.');
                }
            }
            if (isset($flow->controls[$index])) {
                continue;
            }
            if ($step->checkpoint !== null) {
                if (
                    $step->action !== '@checkpoint' ||
                    $step->checkpoint === '' ||
                    strlen($step->checkpoint) > 128 ||
                    ($step->waitEvent !== null &&
                        ($step->waitEvent === '' || strlen($step->waitEvent) > 128))
                ) {
                    $error($index, 'INVALID_CHECKPOINT', 'Declare a bounded checkpoint/event.');
                }
                continue;
            }
            if ($step->parallelActions !== [] && !$parallelAvailable) {
                $error($index, 'PARALLEL_UNAVAILABLE', 'Bind a ParallelExecutor for this flow.');
            }
            $references = $step->parallelActions ?: [$step->action];
            if ($step->compensation !== null) {
                $references[] = $step->compensation;
            }
            foreach ($references as $action) {
                $found = is_string($action) && isset($actions[$action]);
                if (!$found) {
                    foreach ($actions as $entry) {
                        if (($entry['class'] ?? null) === $action) {
                            $found = true;
                            break;
                        }
                    }
                }
                if (!$found) {
                    $error(
                        $index,
                        'ACTION_NOT_FOUND',
                        'Action is not registered: ' .
                            (is_string($action) ? $action : 'invalid declaration')
                    );
                }
            }
        }
        return ['flow' => $flow->name, 'valid' => $errors === [], 'errors' => $errors];
    }
}
