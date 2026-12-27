<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoDroppedReturnValues\Tests\data;

final class Reported
{
    public function statements(Quantity $q, ?Quantity $maybe, Orders $orders, Quantity|Orders $either, bool $yes): void
    {
        $q->plus(1);
        $maybe?->plus(1);
        Quantity::parse(1);
        $orders->save(1);
        twice(1);
        @twice(1);
        (void) Quantity::parse(1);
        $yes && $orders->save(1);
        $either instanceof Orders and $either->save(1);
        $yes ? $orders->save(1) : $orders->touch();
        $maybe ?? twice(1);
        match ($yes) {
            true => $orders->save(1),
            false => $orders->touch(),
        };
        1 |> twice(...);
        for ($i = 0; $i < 3; $orders->save($i), $i++) {
        }
    }

    /** @param callable(): int $make */
    public function values(callable $make): void
    {
        $make();
        (static fn (): int => 1)();
    }

    public function variables(Orders $orders): void
    {
        $unused = Quantity::parse(1);
        $first = $second = twice(1);
        [$a, $b] = [twice(1), 1];
        [$c, $d] = $this->pair();
        $gone = twice(1);
        unset($gone);
        $shadowed = twice(1);
        $inner = static function (int $shadowed): int {
            $lost = twice(1);

            return $shadowed;
        };
        $inner(1) > 0 && $orders->touch();
    }

    /** @return array{int, int} */
    private function pair(): array
    {
        return [1, 2];
    }

    public function results(): void
    {
        array_map(static fn (int $n): Success|Failure => Quantity::parse($n), [1, 2]);
        array_map(static fn (int $n): int => $n, [1, 2]);
    }
}
