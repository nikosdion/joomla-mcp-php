# Integration tests

These tests create a throwaway Joomla site in Docker, start the real MCP server (`mcp4joomla.php server`), and use its tools over standard input and output the way an MCP client does. Joomla is never mocked, and there is no site to configure.

| Service | What it is |
|---|---|
| `db` | MySQL, in memory |
| `php` | PHP-FPM running Joomla |
| `web` | Apache |
| `client` | Runs PHPUnit and the MCP server, on the same PHP version as the site. It sees this repository read-only. |

## Requirements

- Docker with the Compose plugin, `composer` and `unzip`.
- The `akeeba/buildfiles` repository, checked out as `buildfiles` next to this one. It has the shared Docker images, the Joomla download script and the version matrix. Without it the integration tests do not run.
- For the tests of the ticket tools, the Akeeba Ticket System working copy at `../../j5-akeeba/ats` relative to this repository, and `phing` to build it. Without it those tests are skipped, and say so.
- For the tests of the Paddle tools, `E2E_PADDLE=1` in `docker/.env` and the `com_paddle` working copy at `../../j5-akeeba/paddle` relative to this repository, with what it needs to be built. They are off by default: this component only exists on Akeeba's own site.

## Running

```bash
composer test:integration                                      # or tests/integration/docker/run.sh
tests/integration/docker/run.sh --matrix                       # every version pair
tests/integration/docker/run.sh --filter 'tags_list'           # some tests only
tests/integration/docker/run.sh --keep-containers              # leave the site running
tests/integration/docker/run.sh --down                         # remove a site which was left running
```

`run.sh --help` lists all options. The script removes everything it made however it ends, unless told to keep it. After a failure it leaves the site's files in `docker/www`; the next run removes them.

The site can run on another machine over SSH, with `--host=HOST` or the `e2e.docker.host` property. See "Remote E2E hosts" in the README of `buildfiles`. There, `e2e.matrix=1` makes every run a full matrix; use `E2E_MATRIX=0` in the environment to try one pair with `--joomla` and `--php`.

## Versions

The matrix is the shared one, `docker/e2e/matrix` in `buildfiles`: the oldest Joomla we support on the oldest PHP, and the newest on the newest. A run without options uses the newest pair. This matters here, because some filters only exist in Joomla 6.1 or 6.2.

## The tests

| Class | What it tests |
|---|---|
| `ServerTest` | The MCP handshake, the tools which are offered, the command line options, errors |
| `LifecycleTest` | Creating, reading, changing and deleting articles and tags; reading users and configuration |
| `CoreListsTest` | Every list tool of core Joomla, and every filter each of them offers |
| `CreateToolsTest` | Every create tool of core Joomla, with only its required arguments |
| `ExtensionSettingsTest` | Modules, template styles, custom fields, field groups and plugins: creating, changing and deleting them, and their options |
| `MenusTest` | Options of menu items, and aliases |
| `MediaTest` | Media files outside the default folder |
| `ContentHistoryTest` | Keeping and deleting versions of an article |
| `RedirectsTest` | The status codes of redirects |
| `UsersTest` | The default user group of new users |
| `LanguagesTest` | Changing content languages, and the pages of the list of language packages |
| `JoomlaUpdateTest` | Updating Joomla |
| `MessagesTest` | Sending and deleting private messages, and what Joomla refuses |
| `LanguageOverridesTest` | Changing the administrator's language overrides, reading the site's |
| `TicketsTest` | Akeeba Ticket System: searching, filtering and sorting |
| `PaddleTest` | Paddle Integration, only with `E2E_PADDLE=1`: every filter and sort column, creating, changing and deleting every kind of record, and which tools are read-only |

The test which installs a Joomla update is skipped on the newest version, as there is nothing to install. To run it, start from the version before that, e.g. `E2E_MATRIX=0 tests/integration/docker/run.sh --joomla=6.2.1 --filter JoomlaUpdateTest`. Do this whenever you change `JoomlaUpdate.php`.

Joomla silently ignores a filter it does not know, and returns everything. A test which only checks that a filter was sent therefore proves nothing. Each filter is tried on two records: "zebra", which must be found, and "walrus", which must not.

**When you add a list tool or a filter**, add a row to the tables in `CoreListsTest`, or a test to `TicketsTest` or `PaddleTest`. A test fails until you do. If only newer versions of Joomla have the filter, give the row that version: the test is skipped on older ones.

**When you add a create tool**, add a row to `CreateToolsTest::requiredArguments()`. A test fails until you do.

The records come from `Records`, which makes them with our own tools, and from `provision.php`, which makes what our tools cannot.
