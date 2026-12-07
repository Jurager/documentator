<?php

namespace Jurager\Documentator\Parsers;

use Illuminate\Container\Container as BaseContainer;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionUnionType;
use Throwable;

class ValidationParser
{
    public function __construct(protected SourceParser $source, protected Container $container) {}

    /**
     * @param  bool  $documented  The endpoint describes its body with @bodyParam, so failing rules are not reported.
     */
    public function parse(?ReflectionMethod $method, Route $route, bool $documented = false): array
    {
        if ($method === null) {
            return [];
        }

        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $types = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];

            foreach ($types as $type) {
                if (! $type instanceof ReflectionNamedType || ! is_subclass_of($type->getName(), FormRequest::class)) {
                    continue;
                }

                $class = $type->getName();
                // Laravel treats a form request without rules() as having no rules.
                if (! method_exists($class, 'rules')) {
                    continue;
                }

                try {
                    $request = $class::createFrom(Request::create('/'.$route->uri(), $route->methods()[0]), $this->instantiate($class));
                    $request->setContainer($this->container);
                    $requestRoute = clone $route;
                    $requestRoute->bind($request);
                    foreach ($this->placeholderModels($method, $route) as $name => $model) {
                        $requestRoute->setParameter($name, $model);
                    }
                    $request->setRouteResolver(fn () => $requestRoute);
                    $user = $this->placeholderUser();
                    $request->setUserResolver(fn () => $user);
                    $this->prepare($request);

                    $rules = $this->container->call([$request, 'rules']);
                    if (is_array($rules)) {
                        return array_diff_key($rules, $this->routeInput($request, $requestRoute));
                    }

                    if (! $documented) {
                        $this->source->report($class, 'rules() must return an array.');
                    }
                } catch (Throwable $exception) {
                    if (! $documented) {
                        $this->source->report($class, $exception->getMessage());
                    }
                }
            }
        }

        return $this->source->validationRules($method);
    }

    /**
     * Resolve constructor dependencies. build() skips the resolving hooks that validate form requests.
     */
    protected function instantiate(string $class): FormRequest
    {
        return $this->container instanceof BaseContainer ? $this->container->build($class) : new $class;
    }

    /**
     * Input the request fills from its route while preparing, such as $this->merge(['post_id' => $this->route('post')->id]).
     * The client does not send it.
     */
    protected function routeInput(FormRequest $request, Route $route): array
    {
        $values = array_map(fn ($value) => $value instanceof Model ? $value->getKey() : $value, $route->parameters());

        return array_filter($request->all(), fn ($value) => $value !== null && in_array($value, $values, true));
    }

    /**
     * Bind empty model instances to route parameters, so rules may read $this->route('model')->field.
     * Each gets a key, so input copied from it can be told apart from client input.
     */
    protected function placeholderModels(ReflectionMethod $method, Route $route): array
    {
        $models = [];

        foreach ($route->parameterNames() as $name) {
            foreach ($method->getParameters() as $parameter) {
                $type = $parameter->getType();
                if (! in_array($parameter->getName(), [$name, Str::camel($name)], true)
                    || ! $type instanceof ReflectionNamedType
                    || ! is_subclass_of($type->getName(), Model::class)) {
                    continue;
                }

                try {
                    $models[$name] = $this->withCastDefaults($this->container->make($type->getName()));
                    $models[$name]->setAttribute($models[$name]->getKeyName(), PHP_INT_MAX - count($models));
                } catch (Throwable) {
                    // Rules that need this model are reported when they fail.
                }
            }
        }

        return $models;
    }

    /**
     * An empty instance of the default guard's user model, so rules may read $this->user()->field.
     */
    protected function placeholderUser(): ?Model
    {
        try {
            $config = $this->container->make('config');
            $provider = $config->get('auth.guards.'.$config->get('auth.defaults.guard').'.provider');
            $class = $config->get("auth.providers.{$provider}.model");

            return is_string($class) && is_subclass_of($class, Model::class) ? $this->withCastDefaults($this->container->make($class)) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Give cast attributes neutral values, so typed code such as rules(required: $model->localizable) receives a bool.
     */
    protected function withCastDefaults(Model $model): Model
    {
        $attributes = $model->getAttributes();

        foreach ($model->getCasts() as $attribute => $cast) {
            if ($attribute === $model->getKeyName() || array_key_exists($attribute, $attributes) || ! is_string($cast)) {
                continue;
            }

            $value = match (strtolower(explode(':', $cast, 2)[0])) {
                'bool', 'boolean' => false,
                'int', 'integer' => 0,
                'float', 'double', 'real', 'decimal' => '0',
                'string' => '',
                'array', 'json', 'collection' => '[]',
                'object' => '{}',
                default => null,
            };

            if ($value !== null) {
                $attributes[$attribute] = $value;
            }
        }

        $model->setRawAttributes($attributes);

        return $model;
    }

    /**
     * Laravel prepares a form request before reading its rules; requests may initialise state there.
     */
    protected function prepare(FormRequest $request): void
    {
        try {
            (fn () => $this->prepareForValidation())->call($request);
        } catch (Throwable) {
            // A failed preparation surfaces through the rules() error, if the rules depend on it.
        }
    }
}
