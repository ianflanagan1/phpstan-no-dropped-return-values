# phpstan-no-dropped-return-values

A PHPStan rule, published as a Composer package, that reports a call whose return value nothing uses: a bare statement, a `(void)` cast, or a variable the function never reads.

PHPStan gives a rule a node without its parents, so the work is split. `DroppedCallVisitor`, a parser visitor, marks each call whose value is dropped, from the syntax alone, with `BodyVariablesVisitor` finding the variables a function never reads. `NoDroppedReturnValuesRule` then reports a marked call where its type gives a value and the project, or a namespace in `ownNamespaces`, declares the function.

## Checks

The project uses its own tools, not the PHP preset, because it supports PHP 8.3 to 8.5 (the CI matrix) and its fixtures in `tests/data/` break rules on purpose.

The git pre-commit hook, `.githooks/pre-commit`, which `task setup` turns on, runs `task pre-commit`. That task refuses to run while the working tree has unstaged changes or untracked files, so commit with `git add -A && git commit -m "…"`. No Claude Code hook checks this project.

Run each as `devbox run -- task <name>`:

| Task | Runs |
|---|---|
| `fix` | `vendor/bin/php-cs-fixer fix --show-progress none`, with `.php-cs-fixer.php` |
| `fix:check` | `vendor/bin/php-cs-fixer check --show-progress none --diff` |
| `lint` | Nothing: the project has no rules of its own yet |
| `analyze` | `vendor/bin/phpstan analyse --no-progress`, with `phpstan.neon` |
| `test:unit` | `vendor/bin/phpunit` |
| `test:all` (alias `test`) | `test:unit`; there are no other tests |
| `pre-commit` | Refuses unless everything is staged, then `fix`, `lint`, `analyze`, `test:unit`, then `git add -A`; the hook and `task agent:land` run it |
| `check` | `fix:check`, `lint`, `analyze`, `test:all`; for CI |

Parallel agent sessions each work in a slot of the agent worktree pool (`task agent:start`; see `~/projects/go/agent-worktrees/README.md`), configured by `.config/agent-worktrees.toml`. A slot is at `~/agent-worktrees/php/phpstan-rules/no-dropped-return-values/slot-NN`, so a path to anything outside the repository must not be relative.

@~/projects/go/agent-worktrees/AGENT.md
