# Testing

MCP4Joomla uses PHPUnit 10.5 with two test suites: **Unit** (`phpunit.xml.dist`) and **Integration** (`phpunit-integration.xml`).

## Requirements

- PHP 8.1 to 8.6
- Composer dependencies installed (`composer install`)

## Running Tests

```bash
# Run all tests (unit + integration). "phing test" is the same.
composer test

# Unit tests only
composer test:unit

# Integration tests only (requires Docker)
composer test:integration
```

## Test Run Records

The Composer scripts above leave one JSON file per suite in `tests/integration/reports/`, with the commit, the PHP version and each test's outcome. This uses Akeeba's `buildfiles` repository, checked out next to this one. Without it the tests run all the same, unrecorded. The folder is ignored by Git.

## Unit Tests

Unit tests use mocked HTTP clients and do not require a Joomla installation. They cover:

- **Utility traits** — `VarToLogTrait`, `TitleToAliasTrait`, `ArticleTextTrait`, `HandleJoomlaAPIErrorTrait`, `GetDataFromResponseTrait`, `AutoLoggingTrait`
- **HttpDecorator** — URL building, auth header injection, HTTP method delegation
- **Container** — `EnvironmentProvider` validation, `Factory` singleton management
- **Tool classes** — `Articles` and `Tags` CRUD operations with mocked HTTP responses

The tests of the Paddle tools are skipped unless you turn them on. See [below](#tests-of-the-paddle-tools).

### Test Helpers

- **`tests/bootstrap.php`** — Autoloading and the `createJoomlaResponse()` helper function
- **`tests/unit/Stubs/TestContainerTrait.php`** — Sets up `Factory` with a mock `Http` wrapped in a real `HttpDecorator`, a `SpyLogger`, and dummy environment variables
- **`tests/unit/Stubs/SpyLogger.php`** — PSR-3 logger that records all log calls for assertions
- **Trait stubs** (`VarToLogStub`, `TitleToAliasStub`, etc.) — Expose private trait methods as public for direct testing

### How Mocking Works

Tool classes call `Factory::getContainer()->get('http')` to get an `HttpDecorator`. Since `HttpDecorator` is `final`, we cannot mock it directly. Instead, we:

1. Create a PHPUnit mock of `Joomla\Http\Http` (which is not final)
2. Wrap it in a real `HttpDecorator` with logging disabled
3. Inject the whole setup via `Factory::setContainer()`

This lets us set expectations on the mock `Http` while the tool classes use the real `HttpDecorator` code path.

## Integration Tests

Integration tests create a throwaway Joomla site in Docker, start the real MCP server, and use its tools on that site the way an MCP client does. There is nothing to configure. See [`tests/integration/README.md`](tests/integration/README.md) for what you need, the options, and how to add a test for a new tool or filter.

## Tests of the Paddle Tools

The tools of the `Paddle` category are for `com_paddle`, which only exists on Akeeba's own site. Their unit and integration tests are off by default, and are reported as skipped.

To turn both on, set `E2E_PADDLE=1` in `tests/integration/docker/.env`. If there is no such file, copy `env.dist` next to it. The integration tests then build and install `com_paddle` from its working copy, `../../j5-akeeba/paddle` relative to this repository, and stop with an error if it is not there.
