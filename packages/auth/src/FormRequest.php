<?php

declare(strict_types=1);

namespace Corevia\Auth;

use Corevia\Http\{Request, RequestValidator, ApiProblem};
use Corevia\Persistence\{DataModel, DataValidation};

class FormRequest
{
    public const MODEL = null;

    protected function rules(bool $partial): array
    {
        $model = static::MODEL;
        return $model === null
            ? ['name' => ['required', 'string', 'max' => 255]]
            : $model::rules($partial);
    }

    public function validated(Request $request, array $authority = [], bool $partial = false): array
    {
        $input = $request->input();
        if (
            str_starts_with(strtolower($request->header('content-type')), 'application/json') &&
            !str_starts_with(ltrim($request->body), '{')
        ) {
            throw new ApiProblem('INVALID_JSON', 'Use a JSON object.', 400);
        }
        unset($input['_token'], $input['_method']);
        foreach ($authority as $name => $value) {
            if (array_key_exists($name, $input)) {
                throw new DataValidation([$name => ['server_controlled']]);
            }
            $input[$name] = $value;
        }
        $model = static::MODEL;
        if ($model !== null) {
            if (!is_subclass_of($model, DataModel::class)) {
                throw new \LogicException('Form request model must extend DataModel.');
            }
            $input = $model::validate(
                $input,
                $partial,
                !str_starts_with(strtolower($request->header('content-type')), 'application/json')
            );
        }
        $errors = (new RequestValidator())->validate($input, $this->rules($partial));
        if ($errors) {
            throw new DataValidation($errors);
        }
        return $input;
    }
}
