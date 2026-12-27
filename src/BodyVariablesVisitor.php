<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoDroppedReturnValues;

use Override;
use PhpParser\Node;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/**
 * Finds, in the statements of one function's body, the assignments and the variables that are
 * read. Every use of a variable counts as a read unless it can only write it.
 */
final class BodyVariablesVisitor extends NodeVisitorAbstract
{
    /** PHP's functions that read variables by a name no variable in the code shows */
    private const array READ_BY_NAME = ['compact', 'extract', 'get_defined_vars'];

    /** @var array<string, true> */
    private array $read = [];

    /** Whether code reads a variable by a name it holds in a value, which can be any variable's */
    private bool $readsAnyVariable = false;

    /** @var array<int, Variable> The variables only written, by object id */
    private array $onlyWritten = [];

    /** @var list<Assign> */
    private array $assignments = [];

    #[Override]
    public function enterNode(Node $node): ?int
    {
        if ($node instanceof Closure) {
            foreach ($node->uses as $use) {
                $this->readCaptured($use);
            }
        }

        // An arrow function reads its parent's variables; other functions and classes have their own
        if ($node instanceof ClassLike || ($node instanceof FunctionLike && !$node instanceof ArrowFunction)) {
            return NodeVisitor::DONT_TRAVERSE_CHILDREN;
        }

        if ($node instanceof Variable) {
            $this->readVariable($node);
        } elseif ($node instanceof Assign) {
            $this->assignments[] = $node;
            $this->markOnlyWritten($node->var);
        } elseif ($node instanceof Foreach_) {
            $this->markOnlyWritten($node->keyVar);
            $this->markOnlyWritten($node->byRef ? null : $node->valueVar);
        } elseif ($node instanceof Unset_) {
            foreach ($node->vars as $variable) {
                $this->markOnlyWritten($variable);
            }
        } elseif ($node instanceof Include_ || $node instanceof Eval_ || self::readsByName($node)) {
            $this->readsAnyVariable = true;
        }

        return null;
    }

    /**
     * Counts a variable the function shares by reference as read, since code outside its body sees
     * what is written to it
     */
    public function readShared(Node\Param|ClosureUse $shared): void
    {
        if ($shared->byRef && $shared->var instanceof Variable) {
            $this->readVariable($shared->var);
        }
    }

    /**
     * Each assignment that only sets variables, none of which is read, with their names
     *
     * @return list<array{Assign, non-empty-list<string>}>
     */
    public function unreadAssignments(): array
    {
        if ($this->readsAnyVariable) {
            return [];
        }

        $unread = [];

        foreach ($this->assignments as $assignment) {
            $names = [];

            foreach (self::plainVariables($assignment->var) ?? [] as $variable) {
                if (is_string($variable->name)) {
                    $names[] = $variable->name;
                }
            }

            if ($names !== [] && array_intersect_key(array_flip($names), $this->read) === []) {
                $unread[] = [$assignment, $names];
            }
        }

        return $unread;
    }

    private function readCaptured(ClosureUse $use): void
    {
        $this->readVariable($use->var);
    }

    private function readVariable(Variable $variable): void
    {
        if (isset($this->onlyWritten[spl_object_id($variable)])) {
            return;
        }

        if (is_string($variable->name)) {
            $this->read[$variable->name] = true;
        } else {
            $this->readsAnyVariable = true;
        }
    }

    private function markOnlyWritten(?Node $target): void
    {
        foreach (self::plainVariables($target) ?? [] as $variable) {
            $this->onlyWritten[spl_object_id($variable)] = $variable;
        }
    }

    private static function readsByName(Node $node): bool
    {
        return $node instanceof FuncCall
            && $node->name instanceof Name
            && in_array($node->name->toLowerString(), self::READ_BY_NAME, true);
    }

    /**
     * The variables a write to the target sets, or null where it does more than set variables,
     * such as write an element or a property
     *
     * @return list<Variable>|null
     */
    private static function plainVariables(?Node $target): ?array
    {
        if ($target instanceof Variable) {
            return is_string($target->name) ? [$target] : null;
        }

        if (!$target instanceof List_ && !$target instanceof Array_) {
            return null;
        }

        $variables = [];

        foreach ($target->items as $item) {
            // [, $second] skips the first element
            if ($item === null) {
                continue;
            }

            $inner = $item->byRef ? null : self::plainVariables($item->value);

            if ($inner === null) {
                return null;
            }

            $variables = [...$variables, ...$inner];
        }

        return $variables;
    }
}
