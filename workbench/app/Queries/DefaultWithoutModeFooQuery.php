<?php

declare(strict_types=1);

namespace Workbench\App\Queries;

use Override;
use Sylarele\HttpQueryConfig\Enums\FilterType;
use Sylarele\HttpQueryConfig\Query\Query;
use Sylarele\HttpQueryConfig\Query\QueryConfig;
use Workbench\App\Builders\FooBuilder;
use Workbench\App\Models\Foo;

/**
 * Query whose filter default has no mode, as before default modes existed:
 * the type's default mode applies.
 *
 * @extends Query<Foo,FooBuilder>
 */
class DefaultWithoutModeFooQuery extends Query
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
        $config->filter('size')->type(FilterType::Integer)->default(10);
    }
}
