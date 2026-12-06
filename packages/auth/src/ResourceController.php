<?php

declare(strict_types=1);

namespace Corevia\Auth;

use Corevia\Http\{
    ApiProblem,
    ApiResponse,
    Request,
    Response,
    View,
    ResourceSerializer,
    ResourceFlash
};
use Corevia\Core\{Corevia, TenantScope};
use Corevia\Persistence\{DataModel, DataValidation};

class ResourceController
{
    public const MODEL = '';
    public const REQUEST = FormRequest::class;
    public const POLICY = ResourcePolicy::class;
    public const RESOURCE = ResourceSerializer::class;
    public const VIEWS = '';
    public const BASE = '';

    public function __construct(protected readonly Corevia $app) {}

    private function authority(Request $request): array
    {
        $model = static::MODEL;
        $scope = [];
        if (isset($model::FIELDS['owner_id'])) {
            $auth = $request->attributes['auth'] ?? null;
            if (!($auth instanceof AuthContext) || $auth->user === null) {
                throw new ApiProblem('FORBIDDEN', 'Resource authority is required.', 403);
            }
            $scope['owner_id'] = $auth->user['id'];
        }
        if (isset($model::FIELDS['tenant_id'])) {
            $tenant = $request->attributes['tenant_scope'] ?? null;
            if (!($tenant instanceof TenantScope)) {
                throw new ApiProblem('FORBIDDEN', 'Tenant authority is required.', 403);
            }
            try {
                $scope['tenant_id'] = $tenant->namespace('sql-records');
            } catch (\RuntimeException) {
                throw new ApiProblem('FORBIDDEN', 'Tenant authority is unavailable.', 403);
            }
        }
        return $scope;
    }

    private function model(Request $request): DataModel
    {
        $model = $this->app->container->get(static::MODEL);
        if (!($model instanceof DataModel)) {
            throw new \LogicException('Resource model must extend DataModel.');
        }
        $model = $model->scoped($this->authority($request));
        $tenant = $request->attributes['tenant_scope'] ?? null;
        return $tenant instanceof TenantScope && isset($model::FIELDS['tenant_id'])
            ? $model->forTenant($tenant)
            : $model;
    }

    private function guard(Request $request, string $operation, ?array $row = null): void
    {
        $class = class_exists(static::POLICY) ? static::POLICY : ResourcePolicy::class;
        $policy = $this->app->container->get($class);
        if (!($policy instanceof ResourcePolicy) || !$policy->allows($request, $operation, $row)) {
            throw new ApiProblem('FORBIDDEN', 'This resource operation is not authorized.', 403);
        }
    }

    private function serialized(array $row): array
    {
        $model = static::MODEL;
        $serializer = class_exists(static::RESOURCE) ? static::RESOURCE : ResourceSerializer::class;
        return $serializer::make($row, [
            'id',
            ...array_keys($model::FIELDS),
            ...$model::TIMESTAMPS ? ['created_at', 'updated_at'] : []
        ]);
    }

    private function base(Request $request): string
    {
        return $request->attributes['resource_base'] ?? static::BASE;
    }
    private function api(Request $request): bool
    {
        return ($request->attributes['resource_api'] ?? false) === true;
    }

    private function execute(Request $request, callable $work): Response
    {
        try {
            return $work();
        } catch (DataValidation $error) {
            if ($this->api($request)) {
                return ApiResponse::error(
                    'VALIDATION',
                    'Check the resource fields.',
                    422,
                    $error->errors
                );
            }
            $old = [];
            try {
                foreach ($request->input() as $key => $value) {
                    if (
                        is_string($key) &&
                        !ResourceSerializer::sensitive($key) &&
                        !str_starts_with($key, '_') &&
                        (is_scalar($value) || $value === null)
                    ) {
                        $old[$key] = is_string($value) ? substr($value, 0, 4096) : $value;
                    }
                }
            } catch (\Throwable) {
            }
            $id = $request->params['id'] ?? null;
            if (
                isset($request->attributes['admin_resource']) &&
                in_array($request->method, ['GET', 'HEAD'], true)
            ) {
                return $this->page(
                    $request,
                    'error',
                    ['errors' => $error->errors, 'message' => 'Check the resource query.'],
                    422
                );
            }
            return $this->page(
                $request,
                $id === null ? 'create' : 'edit',
                ['row' => $old, 'errors' => $error->errors, 'record_id' => $id],
                422
            );
        } catch (ApiProblem $error) {
            return $this->api($request)
                ? ApiResponse::error($error->errorCode, $error->getMessage(), $error->status)
                : $this->failure($request, $error->getMessage(), $error->status);
        } catch (\JsonException) {
            return $this->api($request)
                ? ApiResponse::error('INVALID_JSON', 'Use a valid JSON object.', 400)
                : $this->failure($request, 'Invalid form', 400);
        } catch (\PDOException $error) {
            if (
                in_array(
                    $error->errorInfo[0] ?? '',
                    ['23000', '23505', '23503', '23502', '23514'],
                    true
                )
            ) {
                return $this->api($request)
                    ? ApiResponse::error(
                        'CONFLICT',
                        'The resource conflicts with an existing constraint.',
                        409
                    )
                    : $this->failure(
                        $request,
                        'The resource conflicts with an existing constraint.',
                        409
                    );
            }
            throw $error;
        }
    }

    private function failure(Request $request, string $message, int $status): Response
    {
        return isset($request->attributes['admin_resource'])
            ? $this->page($request, 'error', ['message' => $message], $status)
            : Response::html('<h1>' . View::escape($message) . '</h1>', $status);
    }

    private function page(
        Request $request,
        string $page,
        array $data = [],
        int $status = 200
    ): Response {
        $auth = $request->attributes['auth'] ?? null;
        $csrf =
            $auth instanceof AuthContext ? $auth->csrf : $request->attributes['csrf_token'] ?? '';
        $model = static::MODEL;
        $view = $this->app->container->get(View::class);
        $values = [
            'fields' => $model::FIELDS,
            'base' => $this->base($request),
            'csrf' => $csrf,
            'errors' => [],
            'row' => [],
            'record_id' => null,
            'notice' => $request->attributes['resource_notice'] ?? null,
            ...$data
        ];
        if (isset($request->attributes['admin_resource'])) {
            return $this->app->container
                ->get(AdminResources::class)
                ->page($request, $page, $values, $status);
        }
        return Response::html(
            $view->render(static::VIEWS . '.' . $page, [
                'fields' => $model::FIELDS,
                'base' => $this->base($request),
                'csrf' => $csrf,
                'errors' => [],
                'row' => [],
                'record_id' => null,
                'notice' => $request->attributes['resource_notice'] ?? null,
                ...$data
            ]),
            $status
        );
    }

    private function redirect(Request $request, string $path, string $notice): Response
    {
        if (
            isset($request->attributes['admin_resource']) &&
            !$this->app->container
                ->get(AdminResources::class)
                ->allows($request, $request->attributes['admin_resource'], 'view')
        ) {
            $action = $request->attributes['admin_resource_action'];
            $path = match ($action) {
                'create' => $this->base($request) . '/create',
                'update' => $this->base($request) . '/' . $request->params['id'] . '/edit',
                default => '/admin'
            };
        }
        $response = Response::redirect($path, 303);
        $flash = $request->attributes['resource_flash'] ?? null;
        return $flash instanceof ResourceFlash ? $flash->set($response, $notice) : $response;
    }

    private function validated(Request $request, bool $partial): array
    {
        if (
            str_starts_with(strtolower($request->header('content-type')), 'application/json') &&
            !str_starts_with(ltrim($request->body), '{')
        ) {
            throw new ApiProblem('INVALID_JSON', 'Use a JSON object.', 400);
        }
        $class = static::REQUEST;
        if (class_exists($class) && $class !== FormRequest::class) {
            return $this->app->container
                ->get($class)
                ->validated($request, $this->authority($request), $partial);
        }
        $input = $request->input();
        unset($input['_token'], $input['_method']);
        foreach ($this->authority($request) as $key => $value) {
            if (array_key_exists($key, $input)) {
                throw new DataValidation([$key => ['server_controlled']]);
            }
            $input[$key] = $value;
        }
        $model = static::MODEL;
        return $model::validate(
            $input,
            $partial,
            !str_starts_with(strtolower($request->header('content-type')), 'application/json')
        );
    }

    public function index(Request $request): Response
    {
        return $this->execute($request, function () use ($request): Response {
            $this->guard($request, 'read');
            $page = $this->model($request)->paginate($request->attributes['query'] ?? []);
            $page['data'] = array_map($this->serialized(...), $page['data']);
            if (!$this->api($request)) {
                return $this->page($request, 'index', ['page' => $page]);
            }
            $data = $page['data'];
            unset($page['data']);
            $base = $this->base($request);
            $page['links'] = [
                'next' =>
                    $page['page'] < $page['last_page']
                        ? $base .
                            '?' .
                            http_build_query([
                                'page' => $page['page'] + 1,
                                'per_page' => $page['per_page']
                            ])
                        : null,
                'previous' =>
                    $page['page'] > 1
                        ? $base .
                            '?' .
                            http_build_query([
                                'page' => $page['page'] - 1,
                                'per_page' => $page['per_page']
                            ])
                        : null
            ];
            return ApiResponse::data($data, 200, $page);
        });
    }

    public function create(Request $request): Response
    {
        return $this->execute($request, function () use ($request): Response {
            $this->guard($request, 'write');
            return $this->page($request, 'create');
        });
    }

    public function show(Request $request, int $id): Response
    {
        return $this->execute($request, function () use ($request, $id): Response {
            $this->guard($request, 'read');
            $row = $this->model($request)->find($id);
            if ($row === null) {
                throw new ApiProblem('NOT_FOUND', 'Resource not found.', 404);
            }
            $this->guard($request, 'read', $row);
            $row = $this->serialized($row);
            return $this->api($request)
                ? ApiResponse::data($row)
                : $this->page($request, 'show', ['row' => $row, 'record_id' => $id]);
        });
    }

    public function store(Request $request): Response
    {
        return $this->execute($request, function () use ($request): Response {
            $this->guard($request, 'write');
            $row = $this->model($request)->create($this->validated($request, false));
            return $this->api($request)
                ? ApiResponse::data($this->serialized($row), 201)->withHeaders([
                    'Location' => $this->base($request) . '/' . $row['id']
                ])
                : $this->redirect($request, $this->base($request) . '/' . $row['id'], 'created');
        });
    }

    public function edit(Request $request, int $id): Response
    {
        return $this->execute($request, function () use ($request, $id): Response {
            $this->guard($request, 'write');
            $row = $this->model($request)->find($id);
            if ($row === null) {
                throw new ApiProblem('NOT_FOUND', 'Resource not found.', 404);
            }
            $this->guard($request, 'write', $row);
            return $this->page($request, 'edit', [
                'row' => $this->serialized($row),
                'record_id' => $id
            ]);
        });
    }

    public function update(Request $request, int $id): Response
    {
        return $this->execute($request, function () use ($request, $id): Response {
            $this->guard($request, 'write');
            $model = $this->model($request);
            $row = $model->find($id);
            if ($row === null) {
                throw new ApiProblem('NOT_FOUND', 'Resource not found.', 404);
            }
            $this->guard($request, 'write', $row);
            $row = $model->update($id, $this->validated($request, true));
            if ($row === null) {
                throw new ApiProblem('NOT_FOUND', 'Resource not found.', 404);
            }
            return $this->api($request)
                ? ApiResponse::data($this->serialized($row))
                : $this->redirect($request, $this->base($request) . '/' . $id, 'updated');
        });
    }

    public function destroy(Request $request, int $id): Response
    {
        return $this->execute($request, function () use ($request, $id): Response {
            $this->guard($request, 'write');
            $model = $this->model($request);
            $row = $model->find($id);
            if ($row === null) {
                throw new ApiProblem('NOT_FOUND', 'Resource not found.', 404);
            }
            $this->guard($request, 'write', $row);
            if (!$model->delete($id)) {
                throw new ApiProblem('NOT_FOUND', 'Resource not found.', 404);
            }
            return $this->api($request)
                ? new Response('', 204)
                : $this->redirect($request, $this->base($request), 'deleted');
        });
    }
}
