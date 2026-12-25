# Security

## Dependency advisories which do not affect this project

Reviewed on 2026-12-25. Ignore these alerts while the conditions below hold.

This MCP server runs on the user's own computer and talks to their AI tool over standard input and output
(`StdioServerTransport`). It opens no port and uses no ReactPHP HTTP server or client. The only Markdown it converts is
the article text which the user's own AI tool sends it, using `League\CommonMark\CommonMarkConverter` with no
extensions.

Review the list again if any of this changes: an HTTP transport, another converter or a CommonMark extension, a use of
`React\Http`, or converting Markdown which does not come from the user's own AI tool.

### league/commonmark 2.8.2

The code is not used:

| Advisory | Needs |
|---|---|
| GHSA-mj63-m3rc-8ppr | `MarkdownToXmlConverter` / `XmlRenderer` |
| GHSA-mh25-x5hq-wrqp | heading permalinks, footnotes or table of contents |
| CVE-2026-71478 (GHSA-29pj-957v-52mc) | `AttributesExtension` |
| GHSA-g2gp-3wwq-f4ph | `AttributesExtension` |
| GHSA-jfm3-95jq-q3rf | `FootnoteExtension` |
| GHSA-f8fg-pg57-v4j8 | `AttributesExtension` |
| GHSA-jjv6-8j6v-6j52 | `SmartPunctExtension` or `AttributesExtension` |
| GHSA-8rr7-cvq3-gmfh | `AttributesExtension` |
| GHSA-3q6v-r5mr-hxv8 | `TableExtension` (GitHub Flavored Markdown) |
| GHSA-97jj-33gv-5xf9 | `DisallowedRawHtml` (GitHub Flavored Markdown) |

The code is used, but there is nobody to attack. These two are denial of service through specially crafted Markdown.
The only process which could be slowed down is the user's own, by text their own AI tool sent:

* GHSA-j8pm-gj4c-rq4x
* CVE-2026-71488 (GHSA-2q4p-g7hv-5rgv)

### react/http 1.11.0

Installed because `php-mcp/server` requires it. Only that package's HTTP transports use it, and we do not.

* CVE-2026-84997 (GHSA-x424-64qh-5j54)
* CVE-2026-104827 (GHSA-g4f2-2pf3-2pwj)
