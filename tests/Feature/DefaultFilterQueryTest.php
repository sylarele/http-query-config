<?php

declare(strict_types=1);

namespace Sylarele\HttpQueryConfig\Tests\Feature;

use Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sylarele\HttpQueryConfig\Http\QueryRequest;
use Sylarele\HttpQueryConfig\Tests\TestCase;
use Workbench\App\Enums\FooState;
use Workbench\Database\Factories\FooFactory;

/**
 * @internal
 */
#[CoversClass(QueryRequest::class)]
final class DefaultFilterQueryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param array<string,mixed> $parameters
     * @param array<int,string> $expected
     */
    #[DataProvider('getDefaultFiltersProvider')]
    public function testShouldApplyDefaultFilters(array $parameters, array $expected): void
    {
        FooFactory::new()
            ->createMany([
                ['name' => 'Carol', 'size' => 50, 'state' => FooState::Inactive],
                ['name' => 'Alice', 'size' => 50, 'state' => FooState::Active],
                ['name' => 'Dave', 'size' => 10, 'state' => FooState::Active],
                ['name' => 'Eve', 'size' => 5, 'state' => FooState::Active],
                ['name' => 'John', 'size' => 50, 'state' => FooState::Pending],
            ]);

        $response = $this
            ->getJson(route('foos.defaults', $parameters))
            ->assertOk();

        self::assertSame($expected, $response->json('data.*.name'));
    }

    /**
     * Defaults when nothing is sent: `size >= 10`, `whereState(active)` and `active`.
     */
    public static function getDefaultFiltersProvider(): Generator
    {
        yield 'defaults only' => [[], ['Alice', 'Dave']];

        // Filter with a default value (`size`, default 10, default mode gte)
        yield 'filter sent without value keeps its default' => [
            ['size' => ['value' => '']],
            ['Alice', 'Dave'],
        ];

        yield 'filter sent with a value and a mode replaces its default' => [
            ['size' => ['value' => 1, 'mode' => 'gte']],
            ['Alice', 'Dave', 'Eve'],
        ];

        yield 'filter sent with a value only uses the type mode, not the default mode' => [
            ['size' => ['value' => 5]],
            ['Eve'],
        ];

        yield 'mode sent without value applies to the default' => [
            ['size' => ['mode' => 'lte']],
            ['Dave', 'Eve'],
        ];

        yield 'negation sent without value applies to the default' => [
            ['size' => ['not' => 1]],
            ['Eve'],
        ];

        yield 'negation sent with a value applies to the value' => [
            ['size' => ['value' => 5, 'not' => 1]],
            ['Alice', 'Dave'],
        ];

        // Filter without default value (`name`)
        yield 'filter without default sent without value is not applied' => [
            ['name' => ['value' => '', 'mode' => 'equals']],
            ['Alice', 'Dave'],
        ];

        // Scope without arguments nor default (`inactive`)
        yield 'scope without default sent empty is not applied' => [
            ['inactive' => ''],
            ['Alice', 'Dave'],
        ];

        yield 'scope of the exclusive group sent replaces the group default' => [
            ['inactive' => 1],
            ['Carol'],
        ];

        // Scope with arguments applied by default (`whereState`)
        yield 'scope sent instead of the exclusive group default' => [
            ['whereState' => ['state' => FooState::Pending->value]],
            ['John'],
        ];

        // Filter listed in `unless` (`state`)
        yield 'filter listed in unless sent with a value' => [
            ['state' => ['value' => FooState::Pending->value]],
            ['John'],
        ];

        yield 'filter listed in unless sent without value keeps the defaults' => [
            ['state' => ['value' => '']],
            ['Alice', 'Dave'],
        ];
    }
}
