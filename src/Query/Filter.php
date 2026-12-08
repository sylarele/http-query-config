<?php

declare(strict_types=1);

namespace Sylarele\HttpQueryConfig\Query;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Override;
use RuntimeException;
use Stringable;
use Sylarele\HttpQueryConfig\Contracts\QueryFilter;
use Sylarele\HttpQueryConfig\Enums\FilterMode;
use Sylarele\HttpQueryConfig\Enums\FilterType;

/**
 * Configures a simple query filter, for a single field.
 *
 * @template TModel of Model
 * @template TBuilder of Builder
 *
 * @implements QueryFilter<TModel, TBuilder>
 */
class Filter implements QueryFilter
{
    /** @var string the database field to filter on */
    protected string $field;

    /** @var FilterType the type of filter (depends on the type of the field) */
    protected FilterType $type = FilterType::String;

    /** @var mixed the default value for the filter */
    protected mixed $default = null;

    /** @var FilterMode|null the mode used with the default value, the type's default mode when null */
    protected ?FilterMode $defaultMode = null;

    /** @var bool whether the filter is a dummy filter (does not affect the query) */
    protected bool $dummy = false;

    /**
     * @param TModel $model the model linked to the query
     * @param string $name the name of the filter on the query
     * @param Closure $mutate internal, used to transform the filter into a scope if scope() is called
     */
    public function __construct(
        protected readonly Model $model,
        protected readonly string $name,
        protected readonly Closure $mutate,
    ) {
        $this->field = $name;
    }

    /**
     * Sets the name of the database field to filter on.
     */
    public function field(string $field): static
    {
        $this->field = $field;

        return $this;
    }

    /**
     * Sets the type of filter.
     *
     * @see FilterType
     */
    public function type(FilterType $type): static
    {
        $this->type = $type;

        return $this;
    }

    /**
     * Sets the default value for the filter, applied when the filter is not sent or sent
     * without value: it cannot be bypassed, only replaced by another value.
     * The mode and the negation sent with the request still apply to it.
     * Ignored when the filter becomes a scope afterwards (`scope()`, `scopeClosure()`):
     * a scope default is set with `->scope()->default()`.
     *
     * @param mixed $value the value, already parsed (e.g. `true` for a boolean filter)
     * @param FilterMode|null $mode the mode used with the default value, the type's default mode when null
     */
    public function default(mixed $value, ?FilterMode $mode = null): static
    {
        $this->default = $value;
        $this->defaultMode = $mode;

        return $this;
    }

    /**
     * Transforms the filter into a scope filter.
     *
     * @param string|null $scopeName the name of the scope on the model, if different from the filter name
     *
     * @see Scope
     */
    public function scope(?string $scopeName = null): Scope
    {
        $mutate = $this->mutate;

        $scope = new Scope(
            model: $this->model,
            name: $this->name,
            scopeName: $scopeName ?? $this->name,
        );

        $mutate($this, $scope);

        return $scope;
    }

    /**
     * @param Closure $callback (Closure(TBuilder<TModel>)): (Closure(mixed...): TBuilder<TModel>)))
     */
    public function scopeClosure(Closure $callback): Scope
    {
        $mutate = $this->mutate;

        $scope = new Scope(
            model: $this->model,
            name: $this->name,
            scopeName: $callback,
        );

        $mutate($this, $scope);

        return $scope;
    }

    /**
     * Marks the filter as a dummy filter (does not affect the query).
     */
    public function dummy(): static
    {
        $this->dummy = true;

        return $this;
    }

    /**
     * @return string the name of the filter
     */
    #[Override]
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return string the name of the database field to filter on
     */
    public function getField(): string
    {
        return $this->field;
    }

    /**
     * @return FilterType the type of filter
     */
    public function getType(): FilterType
    {
        return $this->type;
    }

    /**
     * @return mixed the default value for the filter
     */
    public function getDefault(): mixed
    {
        return $this->default;
    }

    /**
     * @return FilterMode|null the mode used with the default value
     */
    public function getDefaultMode(): ?FilterMode
    {
        return $this->defaultMode;
    }

    /**
     * @return bool whether the filter is a dummy filter
     */
    public function isDummy(): bool
    {
        return $this->dummy;
    }

    /**
     * @return array<string, array<int,string|Stringable|ValidationRule>> the validation rules for the filter
     */
    #[Override]
    public function getValidation(): array
    {
        return [
            'value' => ['nullable', ...$this->getType()->getValueValidation()],
            'not' => ['boolean'],
            'mode' => [Rule::in($this->getType()->getModes(), false)],
        ];
    }

    /**
     * Locks the filter.
     * The default mode is checked here, as the type may be set after the default value.
     */
    #[Override]
    public function lock(): void
    {
        if ($this->defaultMode instanceof FilterMode
            && ! \in_array($this->defaultMode, $this->type->getModes(), true)) {
            throw new RuntimeException(
                \sprintf(
                    'Default mode `%s` is not allowed for filter `%s` of type `%s`.',
                    $this->defaultMode->value,
                    $this->name,
                    $this->type->name,
                ),
            );
        }
    }
}
