<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoDroppedReturnValues\Tests\data;

/** @template-covariant T */
final readonly class Success
{
    /** @param T $value */
    public function __construct(public mixed $value)
    {
    }
}

final readonly class Failure
{
    public function __construct(public string $error)
    {
    }
}

interface Orders
{
    public function save(int $id): int;

    public function touch(): void;

    public function clear(): null;
}

final readonly class Quantity
{
    public function __construct(public int $n)
    {
    }

    /** @return Success<self>|Failure */
    public static function parse(int $n): Success|Failure
    {
        return $n > 0 ? new Success(new self($n)) : new Failure('negative');
    }

    public function plus(int $n): self
    {
        return new self($this->n + $n);
    }

    public static function stop(): never
    {
        exit(1);
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     * @return T
     */
    public static function run(callable $work): mixed
    {
        return $work();
    }
}

final class OwnParser extends \PhpParser\NodeTraverser
{
    public function own(): int
    {
        return 1;
    }
}
