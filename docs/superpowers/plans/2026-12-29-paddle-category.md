# Paddle tool category: implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** offer the Web Services API of `com_paddle` as 34 MCP tools, with `--no-paddle` to turn them off and optional tests.

**Architecture:** one class per resource in `src/Server/Paddle/`, found by the existing discovery. The requests themselves
are in one trait, because all resources work alike. Tests follow those of Tickets, behind the `E2E_PADDLE` setting.

**Spec:** `docs/superpowers/specs/2026-12-29-paddle-category-design.md`

## Global constraints

- PHP 8.1 to 8.6, `strict_types`, Allman braces, tabs. `$this->autologMCPTool()` first in every tool method.
- `readOnlyHint: true` on exactly these 14: `list` and `read` of products, bundles, subscriptions, payments, emails and
  users; `paddle_usernotes_list`; `paddle_statistics_read`.
- Every tool description starts by naming Paddle Integration, and the README says it is for Akeeba's own site only.
- `paddle_secret` is in no argument and in no reply.
- `com_paddle` is not changed. A bug found in it is reported.

## Review focus

1. An update which sends one field must not empty the others (user groups of a product, products of a bundle, dates).
2. A search with `&`, `#`, `+` or Greek must arrive as typed.
3. Dates are UTC, except the email filters, which `com_paddle` reads in the time zone of the token's user.
4. `runAutomations` left out must not reach the API, not even as `0`.
5. A coded refusal (`staff_account`, `user_not_found`) must reach the client as its message.

## Tasks

### 1. `--no-paddle`

Files: `mcp4joomla.php`, `src/Container/OptionsParserProvider.php`, `tests/integration/src/ServerTest.php`.

- [ ] `ServerTest::testNoPaddleOption`: `--no-paddle` offers `tags_list` and no `paddle_*`; together with `--no-ats`, no
  `tickets_*` either. `--categories=Tags,Paddle --no-paddle` offers no `paddle_*`.
- [ ] Replace the `$noAts` block with one list of excluded category names, from both flags.

### 2. Requests

Files: create `src/Utility/PaddleRequestTrait.php`. It uses the error and response traits.

- `paddleGet(string $path, string $type, array $query = []): mixed` (null values in `$query` are not sent)
- `paddleSave(string $method, string $path, string $type, array $data): mixed` (`$method` is `post` or `patch`; null values
  are not sent)
- `paddleDelete(string $path): bool`
- `paddleListQuery(array $filters, ?string $orderBy, ?string $orderDirection, ?int $pageLimit, ?int $pageOffset): array`

### 3. Tools

Files: create `src/Server/Paddle/{Products,Bundles,Subscriptions,Payments,Emails,Statistics,Users,UserNotes}.php`; unit tests
in `tests/unit/Server/Paddle/`, with `tests/unit/Stubs/PaddleTestTrait.php` to skip them unless `E2E_PADDLE=1`.

- [ ] Unit tests first: the request each tool sends, the removal of `paddle_secret`, `runAutomations`, the list of tools and
  which are read-only.
- [ ] Filters: products `search, access, enabled`; bundles `search, enabled`; subscriptions `search, product_id, user_id,
  state, since, until`; payments `search, state, created_after, created_before, paid_after, paid_before`; emails `search,
  key, subscription_id, created_after, created_before`; users `search, state, active, mfa, group_id, registered_after,
  registered_before, lastvisit_after, lastvisit_before`. They are top-level query keys, not `filter[…]`.
- [ ] Sort columns: products `title, paddle_product_id, access, ordering`; bundles `id, title, ordering`; subscriptions `id,
  title, username, user_id, product_id, state, created_on, suspends_on`; payments `id, product_title, username,
  subscription_id, state, created, paid`; emails `id, subscription_id, key, created, product_title, username`; users
  `name, username, email, block, activation, registerDate, lastvisitDate, id`.
- [ ] Create with only the required arguments: products and bundles need `title` (alias made from it, empty image);
  subscriptions `user_id, product_id`; payments `subscription_id` (method `unknown`, reason `other`, state `N`).

### 4. Integration tests

Files: `tests/integration/docker/{run.sh,env.dist}`, `tests/integration/provision.php`, new
`tests/integration/src/PaddleTest.php`, exclusions in `CoreListsTest` and `CreateToolsTest`.

- [ ] `run.sh` reads `E2E_PADDLE` from `.env` before `e2e_remote`; builds and installs the package as it does ATS; dies if the
  working copy is missing.
- [ ] `provision.php` makes a zebra and a walrus of each: user, product, bundle, subscription, payment, email; adds
  `paddle` to its JSON, or null.
- [ ] `PaddleTest`: every filter and sort column, life cycle of each resource, the review focus, exactly 14 read-only tools.
  Skipped when `paddle` is null.
- [ ] Run on the newest pair, then the matrix; run once with the setting off.

### 5. Documentation

`README.md`, `SKILL.md`, server instructions, `list-tools`, `TESTING.md`, `tests/integration/README.md`, `http/paddle.http`,
and a memory entry if something about the API surprised us. Tool and category counts come from `list-tools`.
