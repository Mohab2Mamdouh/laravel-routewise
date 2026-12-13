# Scan & Upgrade Report — laravel-routewise (2026-12-13)

## Summary
Small, well-tested Laravel package (`routewise/laravel`) that turns an app into an MCP server. Code quality is high, so the changes are narrow. One security fix: the OAuth redirect guard was skipped silently under a custom OAuth prefix. Two correctness fixes: enum values containing commas, and results with bad UTF-8 that came back as empty text. Locked dependencies were updated, which took `composer audit` from 41 advisories to 0. Two features were added: the scan now reports tools hidden by a duplicate name, and string and list limits now appear in the tool schema. Tests went from 33 passing to 39 passing, with no failures.

## Stack detected
- PHP library, `php: ^8.3`, Laravel 12/13 components (`illuminate/*`), `laravel/mcp`.
- Dev: PHPUnit 11/12, Orchestra Testbench 10/11, `anthropic-ai/sdk` (behaviour tests).
- CI: GitHub Actions, PHP 8.3 + 8.5, `php -l` syntax check + phpunit. No linter config (no Pint/PHPStan).
- No host PHP: everything ran in Docker (`composer:2` = PHP 8.5.7, `php85-full` = PHP 8.5.12). `php:8.3-cli` cannot run the local `vendor/` because the lock resolves to packages that need PHP >= 8.4.1. CI installs without a lock, so this does not affect CI.

## Pre-existing state
- `git status --porcelain`: clean (no user changes).
- Tests before: **33 passed, 0 failed** (165 assertions), PHP 8.5.12.
- `composer audit` before: **41 advisories across 8 packages** (laravel/framework, laravel/mcp <1.2.1 SSRF, guzzle, symfony/http-kernel high, symfony/routing, symfony/mailer, league/commonmark, nesbot/carbon). All of them were in the locked versions; none was in the package's own code.

## Changes applied
| Area | Change | Why | Files |
|---|---|---|---|
| Security | `RestrictOAuthRedirects` also matches the route name `mcp.oauth.register`, not only the path `oauth/register` | `Mcp::oauthRoutes('custom')` moves the endpoint. The middleware then did nothing, so the prefix-only redirect check came back with no warning. | `src/Http/RestrictOAuthRedirects.php` |
| Bug | Enum `in:` rules are built with `Rule::in()`, so every value is quoted | An enum value containing a comma or a quote was split into several allowed values, and the real value was rejected | `src/Field.php` |
| Bug | Tool results are encoded with `JSON_INVALID_UTF8_SUBSTITUTE \| JSON_THROW_ON_ERROR` | Bad UTF-8 made `json_encode` return `false`, and the model received empty text with no error. Bad bytes are now replaced. Other encoding failures now return a tool error and are reported. | `src/DefinedTool.php` |
| Schema fidelity | `min`/`max` on string, date and url fields become `minLength`/`maxLength`, and on lists `minItems`/`maxItems`. `Field::url()` gets `format: uri`. | Validation already enforced these limits, but the model never saw them, so calls failed that it could have avoided | `src/Field.php` |
| Dead check revived | New `Routewise::declared()` returns every tool, duplicates included. `routewise:scan` and `routewise:sync` pass it to `Readiness::server` | `Readiness::server` already flags duplicate names, but `tools()` removed duplicates first, so the warning could never fire | `src/Routewise.php`, `src/Console/ScanCommand.php`, `src/Console/SyncCommand.php` |
| CLI | `routewise:scan --min` must be a number from 0 to 100, otherwise exit 2 (INVALID). The sync count now counts unique names. | `--min=high` used to become 0, so the CI gate always passed | `src/Console/ScanCommand.php`, `src/Console/SyncCommand.php` |
| Deps | `laravel/mcp` floor raised `^1.1` → `^1.2.1` | Below 1.2.1 has an SSRF advisory. 1.2.1 is verified: a prefer-lowest run resolved to it and those tests pass (see Verification). | `composer.json` |
| Deps (local only) | `composer update` within the existing constraints: framework 13.42→13.46, mcp 1.2.0→1.4.0, anthropic sdk 1.8→1.20, testbench 11.3→11.4, phpunit 12.5.44→12.5.48, and more | Clears all 41 advisories. `composer.lock` is gitignored, so this only changes the local working copy. | `composer.lock` (ignored) |
| DX | `Makefile` with `install`, `update`, `test`, `lint`, `audit`, `check`, all running in Docker `composer:2`, and export-ignored | The host has no PHP. Gives one command that matches the CI checks. | `Makefile`, `.gitattributes` |
| Docs | README covers the duplicate-name scan and the make targets | Keeps the docs accurate | `README.md` |
| Tests | 6 new tests: enum value with a comma, schema limits, bad UTF-8 result, duplicate detection in scan, `--min` validation, OAuth check under a custom prefix. One assertion literal changed from `'in:a,b'` to `'in:"a","b"'`. | The tests cover each change. The literal changed only because the rule string now quotes values; validation behaves the same. | `tests/*.php` |

## Features added
1. **Duplicate tool detection in the scan and sync.** `Routewise::declared()` lists every tool, duplicates included. The scan warns `Two tools are named X; only one can be listed.` when, for example, a registered set and a route both produce `invoices_index`.
2. **Length and size limits in the JSON Schema.** The model now sees `minLength`, `maxLength`, `minItems`, `maxItems` and `format: uri` for limits that `Field` already validated.

## Verification
- `make lint`: `php -l` on src, tests and config gave no errors.
- `make test`: **OK (39 tests, 181 assertions)** on PHP 8.5.7.
- `docker run ... php85-full vendor/bin/phpunit` before the changes, after the dependency update: OK (33 tests, 165 assertions).
- `make audit`: "No security vulnerability advisories found."
- Prefer-lowest check, run on a scratch copy outside the repo with `composer update --prefer-lowest`, which resolves to framework 12.77, mcp 1.2.1, sdk 1.8.0 and testbench 10.8: 32/33 passed. The 1 error, `BehaviourTest::test_the_claude_adapter_sends_the_tools_and_reads_the_calls` (`Psr17FactoryDiscovery::findUriFactory()` undefined), comes from the lowest `php-http/discovery` that `anthropic-ai/sdk` 1.8.0 pulls in. It is dev-only and was already there before these changes. This run was on the code before my edits.
- Not run: PHP 8.3. The locked vendor needs PHP 8.4 or later, and a separate 8.3 install was not done. CI covers 8.3.

## Recommended but NOT applied
| Priority | Item | Reason not applied |
|---|---|---|
| Med | Raise the `illuminate/*` floors to patched framework versions (`^12.77\|^13.46`) | The host app owns its framework version, and Composer's insecure-version blocking already keeps installs away from advisories. Deciding this is a policy call for the owner. |
| Med | Add a `prefer-lowest` CI job, and raise the dev floor of `anthropic-ai/sdk`, or require `php-http/discovery` at a working minimum | Lowest dependencies break one behaviour test. Fixing it needs a CI change plus a choice of minimum versions. |
| Med | `Field::hours()` passes the raw value (`"1:30"`, `"90m"`) to handlers, with no cast to decimal hours | Adding a cast changes what existing handlers receive, so it breaks behaviour. Better added as a new opt-in field or in a major release. |
| Low | Add Laravel Pint (and possibly PHPStan) with a CI step | There is no linter in the project today. Adding one could reformat many files, so it is the owner's decision. |
| Low | `RouteTools::all()` drops two routes with the same tool name silently | Could feed `declared()` the same way. Not urgent. |
| Low | `Field::string()->default(5)` (wrong type for the schema) throws a `TypeError` from the JsonSchema type | Rare developer error. Could check the type in `default()`. |

## Notes for the owner
- Nothing committed. All changes are uncommitted in the working tree, and there were no pre-existing user changes.
- `composer.lock` is gitignored. The dependency upgrades are local only, and CI resolves dependencies fresh.
- A backup of the old lock is at `/tmp/claude-1000/s/671718605970/scratchpad/rw-composer.lock.bak`.
- Behaviour change to note in the changelog: `routewise:scan --min=<not 0-100>` now exits 2 instead of running.
