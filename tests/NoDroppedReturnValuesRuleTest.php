<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoDroppedReturnValues\Tests;

use IanFlanagan\PhpstanRules\NoDroppedReturnValues\NoDroppedReturnValuesRule;
use IanFlanagan\PhpstanRules\NoDroppedReturnValues\Tests\data\Success;
use Override;
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoDroppedReturnValuesRule>
 */
final class NoDroppedReturnValuesRuleTest extends RuleTestCase
{
    private const string DATA = 'IanFlanagan\PhpstanRules\NoDroppedReturnValues\Tests\data\\';

    private const string STATEMENT = 'the call is a statement of its own';

    /** @var list<string> */
    private array $ownNamespaces = [];

    public function test_a_value_nothing_uses_is_reported(): void
    {
        $this->analyse([__DIR__ . '/data/reported.php'], [
            self::droppedValue(11, '`' . self::DATA . 'Quantity::plus()`'),
            self::droppedValue(12, '`' . self::DATA . 'Quantity::plus()`'),
            self::droppedResult(13, '`' . self::DATA . 'Quantity::parse()`'),
            self::droppedValue(14, '`' . self::DATA . 'Orders::save()`'),
            self::droppedValue(15, '`twice()`'),
            self::droppedValue(16, '`twice()`'),
            self::droppedResult(17, '`' . self::DATA . 'Quantity::parse()`', 'the `(void)` cast drops it'),
            self::droppedValue(18, '`' . self::DATA . 'Orders::save()`'),
            self::droppedValue(19, '`' . self::DATA . 'Orders::save()`'),
            self::droppedValue(20, '`' . self::DATA . 'Orders::save()`'),
            self::droppedValue(21, '`twice()`'),
            self::droppedValue(23, '`' . self::DATA . 'Orders::save()`'),
            self::droppedValue(26, '`twice()`'),
            self::droppedValue(27, '`' . self::DATA . 'Orders::save()`', 'the `for` loop uses no value here'),
            self::droppedValue(34, '`$make()`'),
            self::droppedValue(35, 'the callable'),
            self::droppedResult(40, '`' . self::DATA . 'Quantity::parse()`', 'it is assigned to `$unused`, which nothing reads'),
            self::droppedValue(41, '`twice()`', 'it is assigned to `$second`, which nothing reads'),
            self::droppedValue(42, '`twice()`', 'it is assigned to `$a` and `$b`, which nothing reads'),
            self::droppedValue(43, '`' . self::DATA . 'Reported::pair()`', 'it is assigned to `$c` and `$d`, which nothing reads'),
            self::droppedValue(44, '`twice()`', 'it is assigned to `$gone`, which nothing reads'),
            self::droppedValue(46, '`twice()`', 'it is assigned to `$shadowed`, which nothing reads'),
            self::droppedValue(48, '`twice()`', 'it is assigned to `$lost`, which nothing reads'),
            self::droppedResult(63, '`array_map()`'),
        ]);
    }

    public function test_a_call_that_gives_nothing_and_a_value_something_uses_are_allowed(): void
    {
        $this->analyse([__DIR__ . '/data/allowed.php'], []);
    }

    public function test_an_installed_package_in_an_own_namespace_is_held_to_the_rule(): void
    {
        $this->ownNamespaces = ['\PhpParser'];

        $this->analyse([__DIR__ . '/data/ownNamespace.php'], [
            self::droppedValue(11, '`PhpParser\NodeTraverser::traverse()`'),
            self::droppedValue(12, '`' . self::DATA . 'OwnParser::own()`'),
        ]);
    }

    /**
     * @return list<string>
     */
    #[Override]
    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/config.neon'];
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new NoDroppedReturnValuesRule(
            self::getContainer()->getByType(ExprPrinter::class),
            self::createReflectionProvider(),
            $this->ownNamespaces,
            [Success::class],
            dirname(__DIR__),
        );
    }

    /**
     * @return array{string, int, string}
     */
    private static function droppedValue(int $line, string $call, string $how = self::STATEMENT): array
    {
        return [
            sprintf('The value %s returns is dropped: %s.', $call, $how),
            $line,
            'Use the value, or remove the call if it does nothing else. If no caller needs the value, declare the function to return `void`.',
        ];
    }

    /**
     * @return array{string, int, string}
     */
    private static function droppedResult(int $line, string $call, string $how = self::STATEMENT): array
    {
        return [
            sprintf('The value %s returns is dropped: %s.', $call, $how),
            $line,
            'It says whether the call succeeded: return it to the caller, or say what happens on success and on failure.',
        ];
    }
}
