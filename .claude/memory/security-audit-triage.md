# Security audit triage

Rulings on classes of security findings. Do not report these again.

## Saving attachments to a path the LLM chooses is not a vulnerability

`readOnlyHint` and `--non-destructive` are about changes **to the Joomla site**. A tool which only reads from the site
is read-only, even if it writes what it read to the local computer. `tickets_attachments_save_to_file` is therefore
correctly marked `readOnlyHint: true`, stays available with `--non-destructive`, and is exempt from the `--forbidden`
check: its `path` is never sent to the site.

The local destination is chosen by the caller (the LLM), never by the site or the attachment. Writing to any path,
overwriting a file, or writing into `user_code/` because the LLM asked for it, prompt injection included, is a matter
for the permissions of the MCP client.

**Why:** reported and ruled out on 2026-12-29. What is done locally with information received from the site is outside
the purview of this server. Whoever does not want the tool can leave it out of `--tools`, or use `--no-ats`.

**How to apply:** do not relabel the tool, confine its path or add an overwrite guard as a security fix. The ruling does
not cover a tool which changes the site while marked read-only, or a local path which the site's reply controls (e.g.
the file name in `Content-Disposition`): those are still findings.
