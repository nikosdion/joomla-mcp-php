# Integration tests on a throwaway Joomla site

Paths to other repositories are relative to the common projects root, e.g. `j5-akeeba/ats`.

## Why

The integration tests need a Joomla site which somebody configured by hand, so in practice they are skipped: a recorded
run has 4 tests, all skipped. The unit tests replace the HTTP client, so they only prove what we send, never that Joomla
understands it. Three bugs got through that gap and were found by reading code on 2026-12-28:

* a search with a space in it was never sent;
* `&` and `#` cut a search short;
* two ticket filters and two sort columns had names ATS does not know, so they were silently ignored.

The same mistake is all over the tools for core Joomla. Reading Joomla's API controllers shows that they use only about
20 of the roughly 90 filter options of our list tools. Joomla ignores the rest without an error, so an AI client which
asks for the modules in one position gets all modules, and believes they are the ones it asked for.

## Goals

* `composer test` and `phing test` create a real Joomla site, test the server against it, and remove it, with no set-up.
* The tests do what an AI client does: start `mcp4joomla.php` and call its tools over standard input and output.
* A filter or sort option which Joomla or ATS ignores makes a test fail, including one added in the future.
* The core list tools only offer filters which work.
* A run in which nothing was tested is never reported as a pass.

## Not goals

* Testing Joomla or ATS themselves, or AI clients.
* Every one of the 217 tools. This covers the list tools, the CRUD lifecycles of articles and
  tags, and ATS tickets; more can follow.
* Tools which change the installation (`joomlaupdate_*` other than the read-only ones), the PHAR and the Docker image.

## Approaches

| | For | Against |
|---|---|---|
| **A. Drive the real server over stdio (chosen)** | Covers tool discovery, schemas, argument validation, error replies and encoding as well | Needs a small MCP client in the tests |
| B. Call the PHP tool classes, as now | Slightly simpler | Skips all of the above |

ATS is **built from the `j5-akeeba/ats` working copy (chosen)** instead of installed from a released package, so that a
feature of ATS can be tested with this server before it is released.

## The site

`tests/integration/docker/run.sh` is the only entry point. It is ported from the one in
`j5-akeeba/com_datacompliance/tests/integration/docker`, which already builds and installs ATS from its working copy, and drops what we do not need (ARS, NginX, Mailpit, browser
tests). Images, Joomla packages, the version matrix, remote runs and test run records all come from
`akeeba/buildfiles`, as the `e2e-tests` skill describes.

Services in `docker-compose.yml`:

| Service | Image | Role |
|---|---|---|
| `db` | `mysql:8.4`, in memory | The site's database |
| `php` | `akeeba-e2e/php:<version>` | Joomla, and its command line |
| `web` | `akeeba-e2e/web:2.4` | Apache, with our own virtual host: the shared one does not pass the `Authorization` header to PHP |
| `client` | `akeeba-e2e/php:<version>`, running `sleep infinity` | Runs PHPUnit and the MCP server, with this repository mounted read-only |

The client reaches the site as `http://web`. Only the web port is published, on `127.0.0.1`, to look at a site kept with
`--keep-containers`. The client is what makes the PHP version matter: the server under test runs on it.

Steps: clean up an earlier run, start the services, install Joomla with its command line installer, build and install ATS
Pro, provision, run PHPUnit in `client`, remove everything on every way out.

**Matrix:** the shared one, i.e. Joomla 5.4 on PHP 8.1 and the latest Joomla 6 on PHP 8.6. Joomla and the server use the
same PHP version. Without `--matrix` only the newest pair runs, unless the machine's settings for `buildfiles` turn the matrix
on by default. On a remote host the pairs can run at the same time.

**Options:** `--joomla`, `--php`, `--matrix`, `--parallel`, `--host`, `--slot`, `--filter`, `--no-ats`, `--skip-build`,
`--keep-containers`, `--no-tests`, `--down`, `--help`.

**Without ATS:** if there is no `j5-akeeba/ats` working copy, or with `--no-ats`, the ATS tests are reported as skipped,
with the reason, and everything else runs. If ATS is there but does not build or install, the run fails.

**Without `buildfiles`:** `run.sh` stops with a message saying what to check out. The unit tests do not need it.

Building ATS empties its `release` folder, as every build of it does. A remote run builds in a copy, so it does not.

### Provisioning

A PHP script run once in the `php` container, which writes what it made to a git-ignored JSON file for the tests:

* an API token for the Super User: enables the `api-authentication/token` and `user/token` plugins and stores a token
  seed. The method is the one in `j5-akeeba/akeebabackup/tests/integration/docker/provision-api.php`;
* a second user, the author of some tickets;
* with ATS, two ticket categories, which our tools cannot create.

Everything else is created by the tests, with our own tools.

## The tests

PHPUnit 10.5, already a development dependency, with a separate `phpunit-integration.xml`. The classes move to
`tests/integration/src/`, still in the namespace `Dionysopoulos\Mcp4Joomla\Tests\Integration`.

**`McpClient`** starts `mcp4joomla.php server` with the site's address and token, does the MCP handshake, lists all pages
of tools and calls a tool. Every wait has a time limit. When a call fails it includes what the server wrote to its
standard error and log. The token is never printed. Each test class starts one server and stops it at the end.

**`IntegrationTestCase`** gives each test the client, helpers to call a tool and decode its reply, and clean-up of the
records the test made. A site which is missing or does not answer is a **failure**, not a skip.

| Tests | What they check |
|---|---|
| Server | Handshake; the tools listed over stdio are those of `list-tools`; `--categories`, `--no-ats` and `--non-destructive` change the list; an invalid argument and an error from Joomla both come back as error replies |
| Lifecycles | The four existing classes, moved: create, read, update and delete of articles and tags; reading users and configuration |
| Lists | Every list tool of core Joomla works |
| Filters | Every filter and sort option of every core list tool, see below |
| ATS tickets | `filterSearch` with a title, `body:`, `category:` and `id:`; `body:` with spaces, `&`, `#`, `+`, `%` and Greek; status, category, user and priority filters, also together with `body:`; sorting both ways by creation and modification time; `tickets_tickets_open` |

### Filters

A table has one row per tool and option: the value to use, a record which must be in the result, and one which must not.
A filter which is ignored returns both, so the test fails. For a sort option, two records must change places between
ascending and descending.

A guard test reads the tool list from the server and fails if a list tool has a `filter…` or `orderBy` argument which is
neither in the table nor in a short list of exceptions, each with its reason. A new filter therefore cannot be added
without a test.

### Fixing the core filters

The tests come first. The table is filled in from the options we have today, and the failures on the real site, not the
reading of the code, decide what happens to each one. We only offer the filters which Joomla itself supports:

* **Joomla has the filter under another name: send that name.** From the code: the users' group, the plugins' state and
  folder, the extensions' type and state, and the state of all four kinds of categories.
* **Joomla has no such filter: remove the option from the tool.** It never did anything, and offering it misleads the
  client. The description of the tool says what it can filter by.
* **Only Joomla 6 has it** (the state of banners and categories): keep it, mark it as Joomla 6 only in its description,
  and expect its test to be skipped on Joomla 5.4. These are the only skips expected in a run with ATS.

Our own parameter names stay the same where the option stays. This is a separate set of commits from the test site.

## Commands and documentation

* `composer test:unit` stays as it is. `composer test:integration` runs `run.sh`. `composer test` runs both.
* A new `build.xml` has a `test` target which calls `composer test`.
* `tests/integration.config.php.dist` goes away, and so does support for a hand-configured site.
* `TESTING.md` and `AGENTS.md` are updated. `tests/integration/README.md` explains the requirements, the options and the
  matrix.
* `.gitignore` gets the generated files.

## Done when

* The full matrix passes on the remote test host, and two runs at the same time both pass.
* Interrupting a run leaves no container, volume or network behind.
* Reintroducing each of the three bugs above makes a test fail.
* The run records show the tests as passed, with only expected skips.

## Left to the builder

Class names and file layout beyond the above, how the filter table is written, time limits, and how records reach the
host from the read-only client container.
