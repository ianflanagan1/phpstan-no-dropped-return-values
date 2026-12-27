<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoDroppedReturnValues\Tests\data;

use PhpParser\NodeTraverser;

function ownNamespace(NodeTraverser $traverser, OwnParser $own): void
{
    $traverser->traverse([]);
    $own->own();
    strlen('x');
}
