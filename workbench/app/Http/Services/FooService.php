<?php

declare(strict_types=1);

namespace Workbench\App\Http\Services;

use Sylarele\HttpQueryConfig\Contracts\QueryResult;
use Workbench\App\Models\Foo;
use Workbench\App\Queries\DefaultFooQuery;
use Workbench\App\Queries\FooQuery;

class FooService
{
    /**
     * @return QueryResult<Foo>
     */
    public function list(DefaultFooQuery|FooQuery $query): QueryResult
    {
        return Foo::query()
            ->configureForQuery($query)
            ->paginateForQuery($query);
    }
}
