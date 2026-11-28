# Durable branches and supervised jobs

## Opt-in workflow control

Old step/when/pause/retry declarations retain their execution behavior and definition hash
format. New labels and controls are optional. Register every referenced action in the
owning module or its declared dependency closure, including actions in the unselected body.

~~~php
$flow = Flow::define('inventory.availability')
    ->branch(
        'available',
        static fn(State $state): bool => $state->data['in_stock'] === true,
        'reserve',
        'notify',
        'finished',
        version: '1'
    )
    ->label('reserve')->step('inventory.reserve')
    ->label('notify')->step('inventory.notify')
    ->label('finished')->step('inventory.respond')
    ->end();
~~~

Exactly one body runs, followed by the shared merge. The earlier body automatically skips
the other body; no implicit fallthrough into the else path occurs. Reverse label ordering,
nested structured branches, forward jump targets and explicit @end targets are supported.

A branch's first body must start immediately after its decision. Labels are unique,
targets move forward and branches converge within enclosing boundaries. Cycles, overlapping
bodies, jumps into another body, unresolved targets and unreachable steps fail validation
before actions run. Control steps do not accept action retries, compensation or deadlines.

Predicates must be pure boolean functions. They receive a state copy so accidental DTO
mutation cannot leak into the committed state. The boolean selection and chosen target
are persisted before body execution. A resumed checkpoint or retried noncritical action
uses the stored decision; it does not evaluate that branch again.

New-control fingerprints include labels, control/version metadata and predicate source
identity. Mutable captures are runtime inputs, not serialized definition data. Bump the
explicit branch version when changing predicate meaning, particularly when selecting
different closures defined on the same source line. Changed definitions cannot resume or
retry a persisted run. Reusing an idempotency key still retrieves its original result;
it is not permission to rerun an uncertain effect.

~~~sh
php corevia flow:list
php corevia flow:validate
php corevia flow:validate inventory.availability
php corevia flow:run inventory.availability --input=storage/private-input.json --key=unique-operation
php corevia flow:show RUN_ID
php corevia flow:resume RUN_ID
~~~

Diagnostics include step, reason, remediation and owner/source where available.
Runtime validation also rechecks allowed action ownership if a flow object was changed
after boot. An invalid flow cannot execute an initial valid action first and fail only
after that side effect.

## Generate and run a shared job

~~~sh
php corevia make:job Normalize --module=Inventory
php corevia coordination:migrate
php corevia queue:dispatch inventory.normalize --input=storage/private-job.json --idempotent
php corevia queue:work --once
php corevia queue:failed --limit=50
php corevia queue:show JOB_ID
php corevia queue:retry JOB_ID
php corevia queue:cancel JOB_ID
~~~

The explicit jobs catalog is merged with routes/jobs.php. Duplicate public names fail.
Only declared App classes with a healthy owner are loaded. Construction happens inside
the application's job scope, so scoped DI resources are disposed after each job.
Module profiles remain explicit: when selecting COREVIA_PROFILE=worker, include worker
in that module's profiles, for example during make:module --profiles=web,api,worker,full.

Shared queue commands require a SQL connection. A fresh JSON-default app can use its
configured named SQLite connection; an explicit queue.connection remains authoritative.
The generated job is a real deterministic transformation. Replace it with application
work only after defining effect idempotency and I/O timeouts.

The optional fourth handler argument is JobControl. Generated handlers expose it.
Long work should call its checkpoint between bounded chunks:

~~~php
public function __invoke(
    array $input,
    ?JobClaim $claim = null,
    ?ExecutionScope $scope = null,
    ?JobControl $control = null
): array {
    $results = [];
    foreach ($input['chunks'] as $chunk) {
        $control?->checkpoint();
        $results[] = hash('sha256', json_encode($chunk, JSON_THROW_ON_ERROR));
    }
    return ['digests' => $results];
}
~~~

A checkpoint checks cancellation and current ownership, renews the lease and respects the
enclosing work deadline. It cannot interrupt a blocking PHP/native call. Lease renewal
does not extend a parent deadline.

~~~sh
php corevia queue:work --max=50 --lease=120 --job-budget-ms=600000 --budget-ms=900000
~~~

Lease values are 10..3600 seconds; explicit job/loop budgets are bounded to one hour.
The existing default job budget remains just shorter than its lease. Use an explicit
larger job budget with checkpoints for longer work. Use separate queue/business connections
and avoid heartbeats while holding a business write transaction on the same SQLite file.

## Cancellation and failure semantics

- Pending cancellation becomes cancelled immediately; it cannot be claimed.
- Running cancellation becomes cancelling. Only the current fenced owner can acknowledge
  it, or queue maintenance makes it terminal after lease expiry.
- Cancellation is serialized with completion. If completion already won, cancellation
  reports done; if cancellation won, a late success acknowledgment cannot overwrite it.
- A noncooperative handler may still perform effects before returning. Cancelled means the
  queue did not acknowledge successful completion, not that previous I/O was undone.
- Dead jobs can be explicitly retried while unexpired. Their job/effect key is retained.
  Done and cancelled jobs cannot be retried through queue:retry.
- Killed processes cannot run PHP cleanup. Their lease expires; another worker can recover
  the job. Effects still require provider/database idempotency using the stable job key.

WorkQueue's original interface is unchanged. SupervisedQueue is an optional extension.
Existing handlers remain callable, and existing stored job columns do not change.
Upgrade worker processes together before depending on the new cancellation states.

Operator inspection exposes bounded metadata only, never payloads, results or owner tokens.
Queue commands are operator CLI tools; do not expose them directly as public routes.

## Measured acceptance

The local suite exercises SQLite unit interleavings, two independent PHP workers, an
actually killed worker, expiry/reclaim with a stable deduplicated effect key, an 11-second
heartbeat beyond the initial 10-second lease, cooperative cancellation and scoped service
cleanup through the generated-job CLI. The existing 1,000-job worker regression also passes.

Live MySQL/PostgreSQL and multi-host cancellation acceptance are separate deployment
checks. Local SQLite results must not be represented as those external environments.
