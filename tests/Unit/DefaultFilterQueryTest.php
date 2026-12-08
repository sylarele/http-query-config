<?php

declare(strict_types=1);

namespace Sylarele\HttpQueryConfig\Tests\Unit;

use Closure;
use Generator;
use Illuminate\Http\Request;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Sylarele\HttpQueryConfig\Enums\FilterMode;
use Sylarele\HttpQueryConfig\Enums\FilterType;
use Sylarele\HttpQueryConfig\Http\QueryRequest;
use Sylarele\HttpQueryConfig\Query\HigherOrderScopeProxy;
use Sylarele\HttpQueryConfig\Query\Query;
use Sylarele\HttpQueryConfig\Query\QueryConfig;
use Sylarele\HttpQueryConfig\Query\Scope;
use Sylarele\HttpQueryConfig\Query\ScopeValue;
use Sylarele\HttpQueryConfig\Tests\TestCase;
use Workbench\App\Enums\FooState;
use Workbench\App\Http\Requests\IndexDefaultFooRequest;
use Workbench\App\Models\Foo;
use Workbench\App\Queries\DefaultFooQuery;
use Workbench\App\Queries\DefaultWithoutModeFooQuery;

/**
 * @internal
 */
#[CoversClass(QueryRequest::class)]
#[CoversClass(Scope::class)]
#[CoversClass(HigherOrderScopeProxy::class)]
#[CoversClass(QueryConfig::class)]
final class DefaultFilterQueryTest extends TestCase
{
    public function testShouldApplyDefaultsWhenNothingIsSent(): void
    {
        $query = $this->toQuery([]);

        self::assertSame(['whereState', 'active'], $this->scopeNames($query));
        self::assertSame(
            FooState::Active,
            $this->getScope($query, 'whereState')->getArgument('state')->getValue(),
        );

        $filters = $query->getFilters();
        self::assertCount(1, $filters);
        self::assertSame('size', $filters[0]->getName());
        self::assertSame(10, $filters[0]->getValue());
        self::assertSame(FilterMode::GreaterThanOrEqual, $filters[0]->getMode());
    }

    public function testShouldApplyTheTypeModeToADefaultWithoutMode(): void
    {
        $request = new
        /**
         * @extends QueryRequest<DefaultWithoutModeFooQuery>
         */
        class() extends QueryRequest
        {
            #[Override]
            protected function getQuery(): string
            {
                return DefaultWithoutModeFooQuery::class;
            }
        };

        $query = $request::createFrom(Request::create('/', 'GET', []))->toQuery();

        $filters = $query->getFilters();
        self::assertCount(1, $filters);
        self::assertSame(10, $filters[0]->getValue());
        self::assertSame(FilterMode::Equals, $filters[0]->getMode());
    }

    public function testShouldNotApplyDefaultsWhenSent(): void
    {
        $query = $this->toQuery([
            'size' => ['value' => '3'],
            'whereState' => ['state' => FooState::Pending->value],
        ]);

        self::assertSame(['whereState'], $this->scopeNames($query));
        self::assertSame(
            FooState::Pending,
            $this->getScope($query, 'whereState')->getArgument('state')->getValue(),
        );

        $filters = $query->getFilters();
        self::assertCount(1, $filters);
        self::assertSame(3, $filters[0]->getValue());
        self::assertSame(FilterMode::Equals, $filters[0]->getMode());
    }

    public function testShouldApplyDefaultsWhenSentEmpty(): void
    {
        // e.g. an empty option of a select, always submitted by the form: the defaults cannot be bypassed
        $query = $this->toQuery([
            'size' => ['value' => null],
            'whereState' => '',
        ]);

        self::assertSame(['whereState', 'active'], $this->scopeNames($query));

        $filters = $query->getFilters();
        self::assertCount(1, $filters);
        self::assertSame(10, $filters[0]->getValue());
        self::assertSame(FilterMode::GreaterThanOrEqual, $filters[0]->getMode());
    }

    /**
     * @param array<string,mixed> $input
     * @param array<int,string> $expected
     */
    #[DataProvider('getExclusiveScopesProvider')]
    public function testShouldApplyGroupDefaultOnlyWhenNoScopeOfTheGroupIsSent(
        array $input,
        array $expected,
    ): void {
        self::assertSame($expected, $this->scopeNames($this->toQuery($input)));
    }

    public static function getExclusiveScopesProvider(): Generator
    {
        yield 'nothing sent' => [[], ['whereState', 'active']];

        yield 'default scope sent' => [['active' => '1'], ['active']];

        yield 'other scope of the group sent' => [['inactive' => '1'], ['inactive']];

        yield 'other scope of the group sent empty' => [['inactive' => ''], ['whereState', 'active']];
    }

    /**
     * @param Closure(QueryConfig): void $configure
     */
    #[DataProvider('getInvalidDefaultProvider')]
    public function testShouldFailOnInvalidDefault(Closure $configure, string $message): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);

        $config = new QueryConfig(new Foo());
        $configure($config);
        $config->lock();
    }

    public static function getInvalidDefaultProvider(): Generator
    {
        yield 'unknown argument' => [
            static function (QueryConfig $config): void {
                $config
                    ->filter('whereState')
                    ->scope()
                    ->arg('state')
                    ->default(['status' => 'active']);
            },
            'Default argument `status` is not registered on scope `whereState`.',
        ];

        yield 'unknown unless filter' => [
            static function (QueryConfig $config): void {
                $config
                    ->filter('active')
                    ->scope()
                    ->default(unless: ['inactiv']);
            },
            'Scope `active` default depends on `inactiv`, which is not a registered filter.',
        ];

        yield 'default mode not allowed for the type' => [
            static function (QueryConfig $config): void {
                $config
                    ->filter('size')
                    ->default(10, FilterMode::GreaterThanOrEqual)
                    ->type(FilterType::Boolean);
            },
            'Default mode `gte` is not allowed for filter `size` of type `Boolean`.',
        ];

        yield 'unknown scope in group' => [
            static function (QueryConfig $config): void {
                $config
                    ->filters('active', 'inactive')
                    ->scope()
                    ->default('pending');
            },
            'Default scope `pending` is not part of this group (active, inactive).',
        ];
    }

    /**
     * @param array<string,mixed> $input
     */
    private function toQuery(array $input): DefaultFooQuery
    {
        return IndexDefaultFooRequest::createFrom(Request::create('/', 'GET', $input))
            ->toQuery();
    }

    /**
     * @return array<int,string>
     */
    private function scopeNames(Query $query): array
    {
        return array_map(
            static fn (ScopeValue $scope): string => $scope->getName(),
            $query->getScopes(),
        );
    }

    private function getScope(Query $query, string $name): ScopeValue
    {
        $scope = $query->getScope($name);
        self::assertInstanceOf(ScopeValue::class, $scope);

        return $scope;
    }
}
