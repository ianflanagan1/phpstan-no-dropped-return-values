# phpstan-no-dropped-return-values

A PHPStan rule that reports a call whose return value nothing uses.

A function returns a value because a caller needs it, so a call that drops the value is a mistake: a failure nobody sees, or a changed copy that is lost. PHP's `#[\NoDiscard]` reports only a call that is a statement of its own, only where the author remembered the attribute, and lets a `(void)` cast or an unread variable pass. This rule needs no attribute.

## Installation

```sh
composer require --dev ianflanagan1/phpstan-no-dropped-return-values
```

With [phpstan/extension-installer](https://github.com/phpstan/extension-installer) the rule is enabled automatically. Otherwise, include it in your `phpstan.neon`:

```neon
includes:
    - vendor/ianflanagan1/phpstan-no-dropped-return-values/rules.neon
```

Requires PHP 8.3+ and PHPStan 2.4+.

## Whose functions

Every function and method the project declares is held to the rule: those in a file under the directory PHPStan runs in, apart from any `vendor` directory. So is every call of a closure or another callable value.

PHP's own functions and those of installed packages aren't, since many return a value few callers need, as `array_push()` does. Two lists, both empty at first, widen that:

```neon
parameters:
    noDroppedReturnValues:
        # Your own installed packages, held to the rule as the project is
        ownNamespaces:
            - Acme
        # Classes that say whether a call succeeded. A value that is or holds one may not be
        # dropped, whoever declares the function, as when array_map() returns a list of them
        resultTypes:
            - Acme\Result\Success
            - Acme\Result\Failure
```

## What it reports

```php
$set->with($member);              // a statement of its own
@$orders->save($order);
(void) Quantity::parse($text);    // a cast that drops it
$isNew && $orders->save($order);  // the last thing a statement evaluates
$text |> parse(...);
$unused = Quantity::parse($text); // a variable nothing in the function reads
[$a, $b] = pair();                // where neither is read
```

> The value `App\Set::with()` returns is dropped: the call is a statement of its own.
> 💡 Use the value, or remove the call if it does nothing else. If no caller needs the value, declare the function to return `void`.

`unset($unused)` doesn't count as reading a variable.

## What it allows

- A call that returns `void`, `null` or `never`, one whose template type is `void` or `null` in that call included.
- `new`, which PHPStan reports itself where the constructor does nothing else, and `strlen(...)`, which calls nothing.
- A result held by the object a third party's fluent method returns, where that is the object it was called on.

## What it doesn't find

- A variable read in one place and dropped in another: `$r = first(); $r = second(); return $r;` drops the first value.
- One part of an array taken apart: `[$used, $unused] = pair()`.
- A variable at a file's top level, which a file that includes it can read, and any variable of a function that uses `$$name`, `compact()`, `extract()`, `get_defined_vars()`, `include` or `eval()`.
- A value an arrow function returns to a caller that drops it.
- A result that is used but whose failure is ignored, as in `$result instanceof Success && …`.

On a function marked `#[\NoDiscard]`, PHPStan's own report of a call that is a statement appears beside this one. Without the attribute, PHPStan also reports a `(void)` cast.

Identifier: `call.valueDropped`.

## Development

The tools come from [devbox](https://www.jetify.com/devbox) and the tasks from [Task](https://taskfile.dev):

```sh
devbox run -- task setup   # once after cloning: install the Composer dependencies and turn on the git pre-commit hook
devbox run -- task check   # PHP-CS-Fixer, PHPStan and PHPUnit, failing on any problem
```

Before each commit the hook runs `task pre-commit`, which formats with PHP-CS-Fixer, then runs PHPStan and PHPUnit. Stage everything first (`git add -A`): the hook refuses a commit that leaves changes unstaged or files untracked.

To run parallel Claude Code sessions, each in its own worktree, start each with `task agent:start` from the repository root. That needs the agent-worktrees repository checked out at `~/projects/go/agent-worktrees`; the other tasks work without it.

The test in `tests/` is built on PHPStan's `RuleTestCase`, with fixture files in `tests/data/`. The fixtures break the rule on purpose, so PHPStan and PHP-CS-Fixer skip them.

## License

MIT
