<?php

declare(strict_types=1);

namespace Sylarele\HttpQueryConfig\Query;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Override;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use RuntimeException;
use Sylarele\HttpQueryConfig\Contracts\QueryFilter;
use Sylarele\HttpQueryConfig\Exceptions\InvalidScopeArgumentTypeException;
use Sylarele\HttpQueryConfig\Exceptions\ScopeParameterNotFoundException;

/**
 * Similar to filters, but use a Builder scope instead of a database field.
 *
 * @phpstan-import-type ValidationRules from QueryFilter
 *
 * @template TModel of Model
 * @template TBuilder of Builder
 */
class Scope implements QueryFilter
{
    /** @var array<int,ScopeArgument> */
    protected array $arguments = [];

    /** @var array<string,mixed>|null the arguments applied when the scope is not sent or sent empty, null when no default */
    protected ?array $defaultArguments = null;

    /** @var array<int,string> the filters/scopes which, when sent, prevent the default from being applied */
    protected array $defaultUnless = [];

    /**
     * @param TModel $model the model linked to the query
     * @param string $name the name of the filter on the query
     * @param (Closure(TBuilder<TModel>): (Closure(mixed...): TBuilder<TModel>))|string $scopeName the name of the Builder scope to call
     */
    public function __construct(
        protected readonly Model $model,
        protected readonly string $name,
        protected readonly Closure|string $scopeName,
    ) {
    }

    /**
     * Adds a query argument to the scope.
     *
     * @param string $name The query name of the argument
     * @param Closure(ScopeArgument):ScopeArgument|null $config Configures the argument. Accepts a
     *                                                          ScopeArgument instance.
     */
    public function arg(string $name, ?Closure $config = null): static
    {
        $argument = new ScopeArgument($name);

        $this->arguments[] = $argument;

        if ($config instanceof Closure) {
            $config($argument);
        }

        return $this;
    }

    /**
     * Applies the scope by default when it is not sent or sent empty: it cannot be bypassed,
     * only replaced by other arguments.
     *
     * @param array<string,mixed> $arguments the argument values, as the front would send them
     *                                       (they go through the argument transformers)
     * @param array<int,string> $unless filters or scopes which, when sent with a value, prevent
     *                                  the default from being applied (e.g. mutually exclusive scopes)
     */
    public function default(array $arguments = [], array $unless = []): static
    {
        $this->defaultArguments = $arguments;
        $this->defaultUnless = array_values($unless);

        return $this;
    }

    /**
     * @return bool whether the scope is applied by default when not sent
     */
    public function hasDefault(): bool
    {
        return $this->defaultArguments !== null;
    }

    /**
     * @return array<string,mixed> the argument values applied by default
     */
    public function getDefaultArguments(): array
    {
        return $this->defaultArguments ?? [];
    }

    /**
     * @return array<int,string> the filters/scopes preventing the default from being applied
     */
    public function getDefaultUnless(): array
    {
        return $this->defaultUnless;
    }

    /**
     * @return string the name of the scope on the query
     */
    #[Override]
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return (Closure(TBuilder<TModel>): (Closure(mixed...): TBuilder<TModel>))|string the name of the scope on the model
     */
    public function getScopeName(): Closure|string
    {
        return $this->scopeName;
    }

    /**
     * @return array<int,ScopeArgument> the arguments for the scope
     */
    public function getArguments(): array
    {
        return $this->arguments;
    }

    /**
     * Locks the scope.
     * Arguments transformers may be changed to account for implicit model binding.
     */
    #[Override]
    public function lock(): void
    {
        $argumentNames = array_map(
            static fn (ScopeArgument $argument): string => $argument->getName(),
            $this->arguments,
        );

        foreach (array_keys($this->getDefaultArguments()) as $name) {
            if (! \in_array($name, $argumentNames, true)) {
                throw new RuntimeException(
                    \sprintf(
                        'Default argument `%s` is not registered on scope `%s`.',
                        $name,
                        $this->name,
                    ),
                );
            }
        }

        if ($this->arguments === []) {
            return;
        }

        if ($this->scopeName instanceof Closure) {
            $closureName = $this->scopeName;
            $closure = $closureName($this->model->newQuery());
            $reflection = new ReflectionFunction($closure);
        } else {
            $reflection = new ReflectionMethod($this->model->newQuery(), $this->scopeName);
        }

        foreach ($this->arguments as $argument) {
            $parameter = $this->getArgumentParameter($reflection, $argument);

            $argument->resolveTransformer($parameter);
        }
    }

    /**
     * @return ValidationRules the validation rules for the scope
     */
    #[Override]
    public function getValidation(): array
    {
        $result = [];

        if ($this->scopeName instanceof Closure) {
            $closureName = $this->scopeName;
            $closure = $closureName($this->model->newQuery());
            $reflection = new ReflectionFunction($closure);
        } else {
            $reflection = new ReflectionMethod($this->model->newQuery(), $this->scopeName);
        }

        foreach ($this->arguments as $argument) {
            $result[] = $argument->getValidation()
                ?? $this->guessArgumentValidation(
                    reflection: $reflection,
                    argument: $argument,
                );
        }

        return array_merge(...$result);
    }

    /**
     * Guesses a scope argument validation rules, using the reflection API.
     *
     * @return ValidationRules
     */
    protected function guessArgumentValidation(
        ReflectionFunction|ReflectionMethod $reflection,
        ScopeArgument $argument,
    ): array {
        $parameter = $this->getArgumentParameter($reflection, $argument);
        $type = $parameter->getType();

        if (! $type instanceof ReflectionNamedType || ! $type->isBuiltin()) {
            throw new InvalidScopeArgumentTypeException(
                model: $this->model,
                scope: $this,
                argument: $argument,
            );
        }

        return [
            $argument->getName() => [
                $parameter->isOptional() || $type->allowsNull()
                    ? 'nullable'
                    : 'required_with:'.$this->getName(),
                $this->builtinTypeToValidation($argument, $type->getName()),
            ],
        ];
    }

    protected function getArgumentParameter(
        ReflectionFunction|ReflectionMethod $reflection,
        ScopeArgument $argument,
    ): ReflectionParameter {
        $transformer = $argument->getTransformer();

        if ($transformer instanceof Closure) {
            $transformerReflection = new ReflectionFunction($transformer);

            $reflectionParameter = Arr::first($transformerReflection->getParameters());

            if (! $reflectionParameter instanceof ReflectionParameter) {
                throw new ScopeParameterNotFoundException(
                    model: $this->model,
                    scope: $this,
                    argument: $argument,
                );
            }

            return $reflectionParameter;
        }

        $result = Arr::first(
            array: $reflection->getParameters(),
            callback: static fn (
                ReflectionParameter $parameter
            ): bool => $parameter->getName() === $argument->getParameterName(),
        );

        if (! $result instanceof ReflectionParameter) {
            throw new ScopeParameterNotFoundException(
                model: $this->model,
                scope: $this,
                argument: $argument,
            );
        }

        return $result;
    }

    protected function builtinTypeToValidation(ScopeArgument $argument, string $builtin): string
    {
        return match ($builtin) {
            'int' => 'integer',
            'float' => 'numeric',
            'string' => 'string',
            'bool' => 'boolean',
            default => throw new InvalidScopeArgumentTypeException(
                model: $this->model,
                scope: $this,
                argument: $argument,
            ),
        };
    }
}
