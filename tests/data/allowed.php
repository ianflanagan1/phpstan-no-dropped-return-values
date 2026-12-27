<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoDroppedReturnValues\Tests\data;

use PhpParser\NodeTraverser;

final class Allowed
{
    private int $kept = 0;

    public function nothingToUse(Orders $orders, ?Orders $maybe): void
    {
        $orders->touch();
        $maybe?->touch();
        $orders->clear();
        log('x');
        Quantity::run(static function (): void {
        });
        Quantity::stop();
    }

    public function used(Orders $orders, bool $yes): int
    {
        $n = twice(1);
        $this->kept = twice($n);
        $list[] = twice(1);
        if (Quantity::parse(1) instanceof Success) {
            log((string) $orders->save(1));
        }
        $orders->save(1) > 0 && $orders->touch();
        $a = $b = twice(1);
        log((string) $a);
        [$c, $d] = [twice(1), twice(2)];
        log((string) $d);
        $twice = twice(...);
        foreach ([1] as $each) {
            log((string) $twice($each));
        }

        return $orders->save(count($list));
    }

    public function madeWithoutACall(Quantity $q, \Closure $given): void
    {
        $function = twice(...);
        $method = $q->plus(...);
        $static = Quantity::parse(...);
        $value = $given(...);
        $object = new Quantity(1);
        new Quantity(1);
    }

    /** @param int $out */
    public function readElsewhere(int &$out): \Closure
    {
        $out = twice(1);
        $captured = twice(1);
        $byArrow = twice(1);
        static $remembered;
        $remembered = twice(1);
        $f = static fn (): int => $byArrow;

        return static function () use ($captured, $f): int {
            return $captured + $f();
        };
    }

    /** @return array<string, mixed> */
    public function byName(string $name): array
    {
        $listed = twice(1);

        return $name === '' ? compact('listed') : [];
    }

    public function byVariableName(string $name): mixed
    {
        $any = twice(1);

        return ${$name};
    }

    /** @param list<int> $list */
    public function thirdParty(array $list, NodeTraverser $traverser, OwnParser $own): void
    {
        array_push($list, 1);
        sort($list);
        $traverser->traverse([]);
        $own->traverse([]);
    }

    /** @param \ArrayObject<int, Success<int>> $results */
    public function resultsNotReturned(\ArrayObject $results): void
    {
        $results->append(new Success(1));
        $results->count();
    }
}

$topLevel = twice(1);
