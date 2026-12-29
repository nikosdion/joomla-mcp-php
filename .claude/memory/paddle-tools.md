# The Paddle tools

They are for `com_paddle` (`j5-akeeba/paddle`, relative to the common projects root), which only exists on Akeeba's own site.
In production an LLM only gets them with `--non-destructive`. The rest is there for later uses.

### What the tools must never show or offer

`paddle_secret` is removed from every reply about products and from errors, and no tool takes it.

**Why:** the API returns the secret with a product, so that reading one would put it in a conversation.

**How to apply:** only offer a field which the API also returns, or an LLM changes what it cannot see. Every tool with
`readOnlyHint` is in a list in `PaddleToolsTest` and `PaddleTest`; a tool which changes anything must not be added there.

### What com_paddle does differently from Joomla

- Filters are query parameters of their own (`search`, `state`), not `filter[…]`. The sort column is in `list[ordering]`.
- `active` in the list of users is 0 for activated accounts.
- Dates are UTC, but the date filters of emails are in the time zone of the token's user.
- A price, period or discount which is null is not set for the product, and an empty string takes it away. The site then uses
  the one in `defaults`. The price is an exception: the site first asks Paddle for it, which the API does not do.
- An update keeps what it does not mention, including what the API does not show. No read and merge is needed.
- `_runAutomations` of a payment is off when it is left out, unlike in the form of the administrator. Turning it on can also
  activate and unblock the customer's account.

### Two lines of com_paddle

`development` (1.x) is what the site runs and what we test with. The branch for Paddle Billing (2.0) has the same routes and
filters, but its products have neither `product_url` nor `paddle_secret`, and return `params`. It may never be used.

**How to apply:** ignore the 2.0 branch unless the site is about to move to it. Then run the tests with it, and check what
`params` shows to an LLM.
