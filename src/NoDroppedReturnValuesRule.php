<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoDroppedReturnValues;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Pipe;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ErrorType;
use PHPStan\Type\NeverType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Reports a call whose value nothing uses, where the project or one of its own packages declares
 * the function, or where the value says whether the call succeeded.
 *
 * @implements Rule<Expr>
 */
final readonly class NoDroppedReturnValuesRule implements Rule
{
    /**
     * @param list<string> $ownNamespaces The namespaces of installed packages held to the rule as the project is
     * @param list<string> $resultTypes The classes no dropped value may be or hold, whoever returned it
     */
    public function __construct(
        private ExprPrinter $exprPrinter,
        private ReflectionProvider $reflectionProvider,
        private array $ownNamespaces,
        private array $resultTypes,
        private string $projectDirectory,
    ) {
    }

    #[Override]
    public function getNodeType(): string
    {
        return Expr::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $how = $node->getAttribute(DroppedCallVisitor::DROPPED);

        // PHPStan also gives a rule the plain call it makes of a nullsafe one
        if (!is_string($how) || $node->getAttribute('virtualNullsafeMethodCall') === true) {
            return [];
        }

        $callee = $node instanceof Pipe ? $node->right : $node;

        // PHPStan reports a new object nothing uses, where its constructor does nothing else
        if ($callee instanceof New_) {
            return [];
        }

        $value = $scope->getType($node);

        // PHPStan gives a void call null, and one it can't resolve, which it reports itself, an error type
        if ($value->isNull()->yes() || $value instanceof NeverType || $value instanceof ErrorType) {
            return [];
        }

        $holdsResult = $this->holdsResult($value) && !$this->returnsItsObject($callee, $value, $scope);

        if (!$holdsResult && !$this->isOwn($callee, $scope)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'The value %s returns is dropped: %s.',
                $this->describe($callee, $scope),
                $how,
            ))
                ->identifier('call.valueDropped')
                ->line($node->getStartLine())
                ->tip($holdsResult
                    ? 'It says whether the call succeeded: return it to the caller, or say what happens on success and on failure.'
                    : 'Use the value, or remove the call if it does nothing else. If no caller needs the value, declare the function to return `void`.')
                ->build(),
        ];
    }

    private function holdsResult(Type $value): bool
    {
        foreach ($value->getReferencedClasses() as $class) {
            if (!$this->reflectionProvider->hasClass($class)) {
                continue;
            }

            foreach ($this->resultTypes as $resultType) {
                if ($this->reflectionProvider->getClass($class)->is(ltrim($resultType, '\\'))) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether a method gives back what it was called on, as a third party's fluent method does, so
     * that a result it holds is one the caller still has
     */
    private function returnsItsObject(Expr $callee, Type $value, Scope $scope): bool
    {
        return ($callee instanceof MethodCall || $callee instanceof NullsafeMethodCall)
            && TypeCombinator::removeNull($scope->getType($callee->var))->equals(TypeCombinator::removeNull($value));
    }

    private function isOwn(Expr $callee, Scope $scope): bool
    {
        if ($callee instanceof FuncCall && $callee->name instanceof Name) {
            if (!$this->reflectionProvider->hasFunction($callee->name, $scope)) {
                return false;
            }

            $function = $this->reflectionProvider->getFunction($callee->name, $scope);

            return $this->isOwnDeclaration($function->getName(), $function->getFileName());
        }

        $object = $this->calledOn($callee, $scope);

        // A call of a closure or another callable value, whose type the project's code gives
        if ($object === null || !$callee instanceof MethodCall && !$callee instanceof NullsafeMethodCall && !$callee instanceof StaticCall) {
            return true;
        }

        foreach ($object->getObjectClassReflections() as $class) {
            $declaring = $callee->name instanceof Identifier && $class->hasMethod($callee->name->toString())
                ? $class->getMethod($callee->name->toString(), $scope)->getDeclaringClass()
                : $class;

            if ($this->isOwnDeclaration($declaring->getName(), $declaring->getFileName())) {
                return true;
            }
        }

        return false;
    }

    /**
     * The object or class a method is called on, or null where the call is of no method
     */
    private function calledOn(Expr $callee, Scope $scope): ?Type
    {
        if ($callee instanceof MethodCall || $callee instanceof NullsafeMethodCall) {
            return TypeCombinator::removeNull($scope->getType($callee->var));
        }

        if ($callee instanceof StaticCall) {
            return $callee->class instanceof Name
                ? $scope->resolveTypeByName($callee->class)
                : $scope->getType($callee->class)->getObjectTypeOrClassStringObjectType();
        }

        return null;
    }

    /**
     * Names what is called, without the arguments, which can run to many lines
     */
    private function describe(Expr $callee, Scope $scope): string
    {
        if ($callee instanceof FuncCall && $callee->name instanceof Name) {
            return sprintf('`%s()`', $callee->name->toString());
        }

        if ($callee instanceof FuncCall && $callee->name instanceof Variable) {
            return sprintf('`%s()`', $this->exprPrinter->printExpr($callee->name));
        }

        $classes = $this->calledOn($callee, $scope)?->getObjectClassNames() ?? [];

        if (
            $classes !== []
            && ($callee instanceof MethodCall || $callee instanceof NullsafeMethodCall || $callee instanceof StaticCall)
            && $callee->name instanceof Identifier
        ) {
            return sprintf('`%s::%s()`', implode('|', $classes), $callee->name->toString());
        }

        return 'the callable';
    }

    /**
     * Whether the project declares it, in a file of its own rather than one Composer installed, or
     * one of the packages in the own namespaces does
     */
    private function isOwnDeclaration(string $name, ?string $file): bool
    {
        foreach ($this->ownNamespaces as $namespace) {
            if (str_starts_with(strtolower($name), strtolower(trim($namespace, '\\')) . '\\')) {
                return true;
            }
        }

        $directory = rtrim($this->projectDirectory, '/\\') . DIRECTORY_SEPARATOR;

        return $file !== null
            && str_starts_with($file, $directory)
            && !in_array('vendor', explode(DIRECTORY_SEPARATOR, substr($file, strlen($directory))), true);
    }
}
