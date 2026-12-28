<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoDroppedReturnValues;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Pipe;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Cast\Void_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ErrorSuppress;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\For_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;

/**
 * Marks each call whose value nothing uses with how it is dropped, for the rule to read: a rule is
 * given a call without the code around it, which is what says whether its value is used.
 */
final class DroppedCallVisitor extends NodeVisitorAbstract
{
    /** Holds how the value of the call is dropped, as the end of a sentence about the call */
    public const string DROPPED = 'noDroppedReturnValues.dropped';

    /** Holds the variables an assignment writes, as code, where it writes nothing that is read */
    private const string NEVER_READ = 'noDroppedReturnValues.neverRead';

    #[Override]
    public function enterNode(Node $node): null
    {
        if ($node instanceof FunctionLike) {
            self::markUnreadAssignments($node);
        } elseif ($node instanceof Expression) {
            self::markDropped($node->expr, 'the call is a statement of its own');
        } elseif ($node instanceof For_) {
            // PHP uses the value of the last condition alone
            foreach ([...$node->init, ...array_slice($node->cond, 0, -1), ...$node->loop] as $expression) {
                self::markDropped($expression, 'the `for` loop uses no value here');
            }
        }

        return null;
    }

    /**
     * Marks the calls that give the expression its value, where nothing uses that value
     */
    private static function markDropped(Expr $expression, string $how): void
    {
        // strlen(...) makes a closure and calls nothing
        if ($expression instanceof CallLike && $expression->isFirstClassCallable()) {
            return;
        }

        if ($expression instanceof CallLike || $expression instanceof Pipe) {
            $expression->setAttribute(self::DROPPED, $how);

            return;
        }

        if ($expression instanceof Assign) {
            $variables = $expression->getAttribute(self::NEVER_READ);

            if (is_string($variables)) {
                self::markDropped($expression->expr, sprintf('it is assigned to %s, which nothing reads', $variables));
            }

            return;
        }

        if ($expression instanceof Void_) {
            self::markDropped($expression->expr, 'the `(void)` cast drops it');

            return;
        }

        $givers = match (true) {
            $expression instanceof ErrorSuppress => [$expression->expr],
            $expression instanceof BinaryOp\BooleanAnd,
            $expression instanceof BinaryOp\BooleanOr,
            $expression instanceof BinaryOp\LogicalAnd,
            $expression instanceof BinaryOp\LogicalOr,
            $expression instanceof BinaryOp\Coalesce => [$expression->right],
            $expression instanceof Ternary => [$expression->if, $expression->else],
            $expression instanceof Match_ => array_map(static fn (Node\MatchArm $arm): Expr => $arm->body, $expression->arms),
            $expression instanceof Expr\Array_ => array_map(static fn (Node\ArrayItem $item): Expr => $item->value, $expression->items),
            default => [],
        };

        foreach ($givers as $giver) {
            if ($giver !== null) {
                self::markDropped($giver, $how);
            }
        }
    }

    /**
     * Marks each assignment in the function's own body that writes only variables the body never
     * reads. A file's top level isn't searched, since a file that includes it can read its variables.
     */
    private static function markUnreadAssignments(FunctionLike $function): void
    {
        $variables = new BodyVariablesVisitor();

        foreach ([...$function->getParams(), ...($function instanceof Closure ? $function->uses : [])] as $shared) {
            $variables->readShared($shared);
        }

        $traverser = new NodeTraverser($variables);
        $traverser->traverse($function->getStmts() ?? []);

        foreach ($variables->unreadAssignments() as [$assignment, $names]) {
            $assignment->setAttribute(self::NEVER_READ, '`$' . implode('` and `$', $names) . '`');
        }
    }
}
