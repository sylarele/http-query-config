<?php

declare(strict_types=1);

namespace Sylarele\HttpQueryConfig\Query;

use Closure;
use Illuminate\Support\Arr;
use RuntimeException;

/**
 * Applies config to multiple scopes at once.
 */
class HigherOrderScopeProxy
{
    /**
     * @param array<int,Scope> $scopes
     */
    public function __construct(
        protected array $scopes,
    ) {
    }

    /**
     * Adds a query argument to the scope.
     *
     * @param string $name The query name of the argument
     * @param Closure|null $config Configures the argument. Accepts a ScopeArgument instance.
     */
    public function arg(string $name, ?Closure $config = null): static
    {
        foreach ($this->scopes as $scope) {
            $scope->arg($name, $config);
        }

        return $this;
    }

    /**
     * Applies one scope of the group by default, only when none of the group's scopes is sent.
     * Useful for mutually exclusive scopes (e.g. `active` / `inactive`).
     *
     * @param string $name the name of the scope to apply by default
     * @param array<string,mixed> $arguments the argument values, as the front would send them
     * @param array<int,string> $unless other filters or scopes which, when sent with a value, prevent
     *                                  the default from being applied, in addition to the group's scopes
     */
    public function default(string $name, array $arguments = [], array $unless = []): static
    {
        $names = array_map(
            static fn (Scope $scope): string => $scope->getName(),
            $this->scopes,
        );

        $scope = Arr::first(
            $this->scopes,
            static fn (Scope $scope): bool => $scope->getName() === $name,
        );

        if (! $scope instanceof Scope) {
            throw new RuntimeException(
                \sprintf(
                    'Default scope `%s` is not part of this group (%s).',
                    $name,
                    implode(', ', $names),
                ),
            );
        }

        $scope->default(
            arguments: $arguments,
            unless: array_values(array_unique([...array_diff($names, [$name]), ...$unless])),
        );

        return $this;
    }
}
