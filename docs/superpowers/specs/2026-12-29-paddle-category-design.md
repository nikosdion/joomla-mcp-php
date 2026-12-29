# Paddle tool category: design

Approved on 2026-12-29.

## Intent

Offer the Web Services API of `com_paddle`, the component which runs subscriptions and payments on Akeeba's own site, as
MCP tools. Its first user is a ticket helper with read-only access. The whole API is offered, for uses we do not have yet.

## Goals

- A `Paddle` category of 34 tools, on by default like every other category.
- `--non-destructive` leaves exactly its 14 read-only tools.
- `--no-paddle` turns the category off, the way `--no-ats` does for Tickets.
- Everything the user reads about the category says that it is only for Akeeba's own site.
- Its tests are off by default, and one setting in `tests/integration/docker/.env` turns them on.

## Not goals

- Changing `com_paddle`.
- Talking to Paddle's own API.
- Fields which only exist on the `feature/billing-2026` line of `com_paddle`. The target is `development`; the routes are the
  same on both.

## Approaches

1. **A category in `src/Server/Paddle/`, like Tickets. Chosen.** It works with every existing option.
2. Files in `user_code/`. Not shipped or documented with the server.
3. One generic tool which calls any Paddle route. It could not be split into read-only and write access.

## Tools

| Tools | Operations | Route below `v1/paddle` |
|---|---|---|
| `paddle_products_*` | list, read, create, update, delete | `products` |
| `paddle_bundles_*` | list, read, create, update, delete | `bundles` |
| `paddle_subscriptions_*` | list, read, create, update, delete | `subscriptions` |
| `paddle_payments_*` | list, read, create, update, delete | `payments` |
| `paddle_emails_*` | list, read, delete | `emails` |
| `paddle_statistics_read` | read | `statistics` |
| `paddle_users_*` | list, read, update, activate, passwordreset, mfareset | `users` |
| `paddle_usernotes_*` | list, create, update, delete | `users/{id}/notes`, `usernotes/{id}` |

The list, read and statistics tools have `readOnlyHint: true`; no other tool does.

- **Password reset** returns a working reset link. Its description says so. It is never offered with `--non-destructive`.
- **`paddle_secret`** is removed from every reply of the product tools, and no tool takes it as an argument.
- **Payment automations** (`_runAutomations`) change the subscription and can email the customer. They run only when the call
  asks for them; the argument defaults to false, and its description says what it does.
- **Subscriptions**: the descriptions of the tools which save say that this changes the customer's user groups.
- **Products** take only fields which the API also returns. This includes the price, periods and discounts since
  `com_paddle` 1.4.5, which returns them together with the defaults of the site; before that they were left out: an LLM must
  not change what it cannot see.
- List tools offer only the filters and sort columns which `com_paddle` has.

## Turning the category off

`--no-paddle` works like `--no-ats`: it always wins, even if `--tools` or `--categories` name what it leaves out. The code for
`--no-ats` in `mcp4joomla.php` is generalised to a list of excluded categories instead of being copied.

## Documentation

`README.md` (option, precedence, tool and category counts, a note on the category), `SKILL.md`, the server's instructions,
`list-tools`, `TESTING.md`, `tests/integration/README.md`, and sample requests in `http/paddle.http`.

## Tests

- `E2E_PADDLE=1` in `tests/integration/docker/.env` turns on the unit and the integration tests of the category. `env.dist`
  has it as `0`. Without it they are skipped, and say why.
- When it is on, `run.sh` builds `j5-akeeba/paddle` (relative to the common projects root) from its working copy and installs
  it. A missing working copy is then an error, not a skip.
- The setting is read before the run is sent to a remote host, so that the working copy is sent along.
- The site has no Paddle credentials, and Joomla's email is off.
- Covered: every tool, every list filter (on one record which must be found and one which must not), create tools with only
  their required arguments, that updates keep what they do not mention, that `paddle_secret` never appears in a reply, and
  that `--non-destructive` offers exactly the 14 read-only tools.
- The tests of `--no-paddle` itself need no `com_paddle`, and always run.

## Left to the builder

File layout inside `src/Server/Paddle/`, the wording of descriptions, and the test records.
