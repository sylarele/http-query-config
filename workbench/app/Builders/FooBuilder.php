<?php

declare(strict_types=1);

namespace Workbench\App\Builders;

use Illuminate\Database\Eloquent\Builder;
use Sylarele\HttpQueryConfig\Concerns\HttpBuilder;
use Workbench\App\Enums\FooState;
use Workbench\App\Models\Foo;

/**
 * @extends Builder<Foo>
 */
final class FooBuilder extends Builder
{
    /** @use HttpBuilder<Foo> */
    use HttpBuilder;

    public function whereName(string $value): self
    {
        return $this
            ->when(
                $value,
                static fn ($query) => $query->where('name', '=', $value)
            );
    }

    public function active(): self
    {
        return $this->where('state', '=', FooState::Active);
    }

    public function inactive(): self
    {
        return $this->where('state', '=', FooState::Inactive);
    }

    public function whereStateDefault(FooState $state = FooState::Active): self
    {
        return $this->where('state', '=', $state);
    }

    public function whereState(FooState $state): self
    {
        return $this->where('state', '=', $state);
    }

    /**
     * @param array<int,FooState> $states
     */
    public function whereStates(array $states): self
    {
        $this->whereIn('state', $states);

        return $this;
    }
}
