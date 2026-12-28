# Security

## Dependency advisories which do not affect this project

Reviewed on 2026-12-28. Ignore these alerts while the conditions below hold.

This MCP server runs on the user's own computer and talks to their AI tool over standard input and output
(`StdioServerTransport`). It opens no port.

### laminas/laminas-diactoros 2.26.0

Installed because `joomla/http` 3.x requires version 2 of it. The fix is only in version 3.

* GHSA-j3w3-jvjp-wgcf: needs a request built with this package's `Uri`, with a host name from an untrusted source.
  `joomla/http` only uses its `Response` and `Stream`, and the host is the one in the user's own `JOOMLA_BASE_URL`.

Review this again if we use `Laminas\Diactoros\Uri` or its request classes, or if a version of `joomla/http` which we
can use allows version 3.
