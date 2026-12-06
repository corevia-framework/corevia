<?php
declare(strict_types=1);
namespace Corevia\Core;

final readonly class JobWorker
{
    public function __construct(
        private WorkQueue $queue,
        private ScopeManager $scopes,
        private array $handlers,
        private int $leaseSeconds = 120,
        private ?int $budgetMilliseconds = null
    ) {
        if ($leaseSeconds < 10 || $leaseSeconds > 3600) {
            throw new \InvalidArgumentException('Worker lease must be 10..3600 seconds.');
        }
        if (
            $budgetMilliseconds !== null &&
            ($budgetMilliseconds < 1 || $budgetMilliseconds > 3600000)
        ) {
            throw new \InvalidArgumentException('Job budget must be 1ms..1h.');
        }
    }

    public function once(?int $now = null): array
    {
        $now ??= $this->queue->clock();
        $claim = $this->queue->claim($now, $this->leaseSeconds);
        if ($claim === null) {
            return ['status' => 'empty'];
        }
        $handler = $this->handlers[$claim->task] ?? null;
        if (!is_callable($handler)) {
            $ok = $this->fail($claim, $now, null, true);
            return ['status' => $ok ? 'unknown_task' : 'lease_lost', 'id' => $claim->id];
        }
        $control = new JobControl($this->queue, $claim, $this->leaseSeconds);
        try {
            $result = $this->scopes->run(
                'job',
                fn(ExecutionScope $scope) => WorkContext::run(
                    new Deadline(
                        $this->budgetMilliseconds ?? max(1, ($this->leaseSeconds - 1) * 1000)
                    ),
                    fn() => $handler($claim->input(), $claim, $scope, $control)
                ),
                ['job_id' => $claim->id, 'attempt' => $claim->attempt]
            );
            if (!is_array($result)) {
                throw new \LogicException('Job handlers return an array.');
            }
            $ok = $this->queue->complete($claim, $result, $this->queue->clock());
            if (!$ok && $control->acknowledgeCancellation()) {
                return ['status' => 'cancelled', 'id' => $claim->id];
            }
            return ['status' => $ok ? 'completed' : 'lease_lost', 'id' => $claim->id];
        } catch (JobCancelled $error) {
            return $error->wasAcknowledged()
                ? ['status' => 'cancelled', 'id' => $claim->id]
                : $this->failed($claim, $control, $error);
        } catch (JobLeaseLost) {
            return ['status' => 'lease_lost', 'id' => $claim->id];
        } catch (\Throwable $error) {
            return $this->failed($claim, $control, $error);
        }
    }
    private function fail(
        JobClaim $claim,
        int $now,
        ?\Throwable $error,
        bool $permanent = false
    ): bool {
        return $this->queue instanceof FailureReportingQueue
            ? $this->queue->failWithDiagnostic($claim, $now, $error, $permanent)
            : $this->queue->fail($claim, $now, $permanent);
    }
    private function failed(JobClaim $claim, JobControl $control, \Throwable $error): array
    {
        if ($control->acknowledgeCancellation()) {
            return ['status' => 'cancelled', 'id' => $claim->id];
        }
        $ok = $this->fail($claim, $this->queue->clock(), $error);
        return ['status' => $ok ? 'failed' : 'lease_lost', 'id' => $claim->id];
    }
}
