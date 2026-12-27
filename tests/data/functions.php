<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoDroppedReturnValues\Tests\data;

function twice(int $n): int
{
    return $n * 2;
}

function log(string $line): void
{
    echo $line;
}
