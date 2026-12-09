<?php

declare(strict_types=1);

namespace Workbench\App\Http\Requests;

use Override;
use Sylarele\HttpQueryConfig\Http\QueryRequest;
use Workbench\App\Queries\DefaultFooQuery;

/**
 * @extends QueryRequest<DefaultFooQuery>
 */
class IndexDefaultFooRequest extends QueryRequest
{
    #[Override]
    protected function getQuery(): string
    {
        return DefaultFooQuery::class;
    }
}
