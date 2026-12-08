<?php

declare(strict_types=1);

namespace Workbench\App\Queries;

use Illuminate\Validation\Rules\Enum;
use Override;
use Sylarele\HttpQueryConfig\Enums\FilterMode;
use Sylarele\HttpQueryConfig\Enums\FilterType;
use Sylarele\HttpQueryConfig\Enums\SortOrder;
use Sylarele\HttpQueryConfig\Query\Query;
use Sylarele\HttpQueryConfig\Query\QueryConfig;
use Sylarele\HttpQueryConfig\Query\ScopeArgument;
use Sylarele\HttpQueryConfig\Transformers\EnumTransformer;
use Workbench\App\Builders\FooBuilder;
use Workbench\App\Enums\FooState;
use Workbench\App\Models\Foo;

/**
 * Query whose filters and scopes are applied by default when not sent.
 *
 * @extends Query<Foo,FooBuilder>
 */
class DefaultFooQuery extends Query
{
    /**
     * @return class-string<Foo>
     */
    #[Override]
    protected function model(): string
    {
        return Foo::class;
    }

    #[Override]
    protected function configure(QueryConfig $config): void
    {
        // Filter with a default value and mode
        $config
            ->filter('size')
            ->type(FilterType::Integer)
            ->default(10, FilterMode::GreaterThanOrEqual);

        // Filter without default value
        $config->filter('name')->type(FilterType::String);

        // Filter without default value on the same field as the state scopes:
        // sent with a value, it prevents their defaults from being applied
        $config->filter('state');

        // Scope with arguments applied by default
        $config
            ->filter('whereState')
            ->scope()
            ->arg(
                'state',
                static fn (ScopeArgument $arg): ScopeArgument => $arg
                    ->withValidation([
                        'required_with:whereState',
                        'string',
                        new Enum(FooState::class),
                    ])
                    ->transform(new EnumTransformer(FooState::class))
            )
            ->default(['state' => FooState::Active->value], unless: ['active', 'inactive', 'state']);

        // Mutually exclusive scopes, `active` applied when none of them nor `whereState` / `state` is sent
        $config
            ->filters('active', 'inactive')
            ->scope()
            ->default('active', unless: ['whereState', 'state']);

        $config->sorts('id');
        $config->defaultSort('id', SortOrder::Ascending);
    }
}
