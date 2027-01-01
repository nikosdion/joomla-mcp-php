# MCP4Joomla

A STDIO [Model Context Protocol](https://modelcontextprotocol.io/) (MCP) server for Joomla, written in PHP.

**Quick facts**

* Runs on: your computer
* MCP transport: STDIO
* Usable with local AI Tools (e.g. Claude Code): ✅ Yes
* Usable with hosted AI Tools (e.g. ChatGPT): ❌ No

> [!TIP]
> If you're looking for an MCP server which can be used with hosted AI tools, please see [`MCP4j`](https://github.com/nikosdion/mcp4j).

## What is this?

An [MCP (Model Context Protocol)](https://en.wikipedia.org/wiki/Model_Context_Protocol) server allows a large language model (LLM, also known as “AI”) to interact with external software.

This MCP server is an implementation of the MCP protocol for Joomla 5 and later. It sits between your LLM and your Joomla installation, allowing the LLM to interact with your Joomla installation. The ultimate goal is to make Joomla a first-class citizen in LLMs, allowing you to build and manage your Joomla sites using LLMs without having to write any code or take any manual steps.

The MCP server covers the core Joomla web services, but also some Akeeba extensions. This repository is not affiliated with or endorsed by Akeeba Ltd.

## Requirements

* PHP 8.1 to 8.6 inclusive; PHP 8.4 recommended.
* A Joomla 5.2 or later installation, including 6.x
* A Joomla API token for a Super User account.

## Usage

Clone this repository.

Go into the repository and run `composer install` to install the dependencies.

Edit your MCP configuration file and add this MCP server (the object you see under the `MCP4Joomla` key in the sample MCP config file below):

```json
{
	"mcpServers": {
		"MCP4Joomla": {
			"command": "/usr/bin/php",
			"args": [
				"/path/to/joomla-mcp-php/mcp4joomla.php",
                "server"
			],
			"env": {
				"JOOMLA_BASE_URL": "https://www.example.com",
				"BEARER_TOKEN": "your_joomla_api_token"
			}
		}
	}
}
```

Where:

* `/usr/bin/php` is the path to your PHP CLI executable.
* `/path/to/joomla-mcp-php/mcp4joomla.php` is the path to the `mcp4joomla.php` file.
* `https://www.example.com` is the base URL of your Joomla installation, _without_ the trailing `/api`, _without_ the trailing `/index.php`.
* `your_joomla_api_token` is the Joomla API token for any active Super User account of your Joomla installation, something that looks like `c2hhMjU2OjI5NDoxNmI5NzU3NWY1YTFhYTBmYWViNjUyMTRlZThmYzc1NTBiYWNkNmM4MjQ5N2ExYzllM2FjY2I5ODYxZjMxOGMx`.

### Using with Claude Code

You can add MCP4Joomla to [Claude Code](https://docs.anthropic.com/en/docs/claude-code) using the `claude mcp add` command.

> [!IMPORTANT]
> MCP4Joomla provides 242 tools across 22 categories. Claude Code cannot handle this many tools reliably — it will only see a subset of them. **You should always use `--categories` to limit the server to only the categories you need for your session.** Use `php mcp4joomla.php list-tools` to see available categories.

For example, to work with content articles and contacts:

```bash
claude mcp add mcp4joomla --transport stdio \
  -e JOOMLA_BASE_URL=https://www.example.com \
  -e BEARER_TOKEN=your_joomla_api_token \
  -- /usr/bin/php /path/to/joomla-mcp-php/mcp4joomla.php server \
  --categories=Content,Contact
```

To use the PHAR archive instead:

```bash
claude mcp add mcp4joomla --transport stdio \
  -e JOOMLA_BASE_URL=https://www.example.com \
  -e BEARER_TOKEN=your_joomla_api_token \
  -- /usr/bin/php /path/to/mcp4joomla.phar server \
  --categories=Content,Contact
```

You can combine `--categories` with other options like `--non-destructive` for read-only access:

```bash
claude mcp add mcp4joomla --transport stdio \
  -e JOOMLA_BASE_URL=https://www.example.com \
  -e BEARER_TOKEN=your_joomla_api_token \
  -- /usr/bin/php /path/to/joomla-mcp-php/mcp4joomla.php server \
  --categories=Content,Menus,Tags --non-destructive
```

By default, the server is added to your local scope (current project, current user). Use `--scope project` to share the configuration with your team via `.mcp.json`, or `--scope user` to make it available across all your projects.

You can verify the server was added with `claude mcp list`, and check server status with `/mcp` inside Claude Code.

### Command line options

The `server` command accepts the following optional arguments:

| Option | Description |
|--------|-------------|
| `--debug` / `-d` | Enable debug mode (verbose logging of all parameters and API requests/responses). |
| `--log=PATH` / `-l PATH` | Specify a custom log file path. |
| `--no-ats` | Exclude all ATS (Akeeba Ticket System) tools. Use this if your site does not have Akeeba Ticket System installed. |
| `--no-paddle` | Exclude all Paddle tools. Use this unless your site is Akeeba's own; see [The Paddle category](#the-paddle-category). |
| `--no-schema` | Strip `#[Schema]` descriptions and constraints from tool input schemas, keeping only parameter types and defaults. Reduces context size for LLMs with limited context windows. |
| `--categories=LIST` / `-c LIST` | Comma-separated list of category names to include (case-insensitive). Only tools from these categories will be exposed. |
| `--tools=LIST` / `-t LIST` | Comma-separated list of tool names to include. Only these exact tools will be exposed. |
| `--non-destructive` / `-r` | Only expose read-only tools (no create, update, or delete). |
| `--forbidden=SECRET` | Block any write-tool call whose parameters contain `SECRET`. Repeat the option for multiple secrets (e.g. `--forbidden=ghp_abc --forbidden=s3cr3t`). The Joomla API token is always protected automatically; use this option for additional secrets such as GitHub tokens, (S)FTP passwords, or any other value you never want written to your site. |

**Combining options:** a tool is only exposed if every option you use allows it. `--categories` and `--tools` choose what to include. `--no-ats` and `--no-paddle` always leave out the Tickets and Paddle categories, even if `--categories` or `--tools` name them. `--non-destructive` leaves out every tool which can change something.

For example, to start the server with only the Content and Tags categories and debug logging:

```json
{
	"mcpServers": {
		"MCP4Joomla": {
			"command": "/usr/bin/php",
			"args": [
				"/path/to/joomla-mcp-php/mcp4joomla.php",
				"server",
				"--categories=Content,Tags",
				"--debug"
			],
			"env": {
				"JOOMLA_BASE_URL": "https://www.example.com",
				"BEARER_TOKEN": "your_joomla_api_token"
			}
		}
	}
}
```

### The Paddle category

> [!IMPORTANT]
> The tools of the `Paddle` category (`paddle_*`) are **only for Akeeba's own site**. They need Paddle Integration (`com_paddle`), the component which sells subscriptions there. It is not available to anyone else.

On any other site these tools are offered, but every call to them fails. Leave them out with `--no-paddle`, or by choosing the categories you need with `--categories`.

They work with products, bundles, subscriptions, payments, sent emails, sales statistics, customers' user accounts, and the notes of the staff about users. This is personal data. To only let an LLM read it, use `--non-destructive`:

```bash
php mcp4joomla.php server --categories=Tickets,Paddle --non-destructive
```

Some of the tools which change something do more than their name says:

* `paddle_subscriptions_create` and `paddle_subscriptions_update` also change the user groups of the customer.
* `paddle_payments_create` and `paddle_payments_update` only change the record of the payment, unless `runAutomations` is true. Then they can also activate, extend or end the subscription, unblock the customer's account, record that they agreed to the terms of service, and email them.
* `paddle_users_passwordreset` returns a password reset link to the LLM. Whoever has it can take over the account.

The Paddle secret of a product is neither shown nor changed.

The prices, periods and discounts of products need Paddle Integration 1.4.5 or later.

### Listing available tools

To see all available tool categories and their tools, run:

```bash
php mcp4joomla.php list-tools
```

This command does not require the `JOOMLA_BASE_URL` or `BEARER_TOKEN` environment variables. It prints each category name followed by its tools, indented with two spaces.

### Using with small context window models

> [!IMPORTANT]
> If you are using LM Studio you **MUST** set the **Context Overflow** to a "Rolling Window" instead of "Truncate Middle". Failure to do so will result in the LLM going into an infinite loop calling the same MCP tool over and over.

The MCP server provides 242 tools across 22 categories. The JSON schema for these tools is quite large. LLMs with small context windows may not be able to use all tools, or may fail as their context is overrun. You can reduce context usage in several ways:

* **`--categories`** — Only expose the categories you need (e.g. `--categories=Content,Tags`).
* **`--tools`** — Only expose specific tools by name (e.g. `--tools=content_articles_list,tags_list`).
* **`--no-ats`** — Exclude all ATS (Akeeba Ticket System) tools if your site doesn't use ATS.
* **`--no-paddle`** — Exclude all Paddle tools, which only work on Akeeba's own site.
* **`--non-destructive`** — Only expose read-only tools, preventing any data modification. Useful as a safety measure.
* **`--no-schema`** — Strip parameter descriptions and constraints from the tool schemas, significantly reducing context size.

Furthermore, Joomla produces fairly large JSON responses, which can easily overrun the context window of the LLM. This is especially true if you are asking the LLM to work on large datasets, like dozens or hundreds of articles.

If you are using LM Studio I strongly advise you to set the **Context Overflow** option (right hand menu, Model tab, Settings, click on All to expose it) to **Rolling Window** instead of the default "Truncate Middle". Moreover, you should only choose the MCP tools you need to use for your request (again, right hand menu, Program tab, click on the Tools of your MCP definition and uncheck the ones you don't need).

## Using the PHAR archive

Instead of cloning the repository, you can use a pre-built PHAR archive for easier deployment.

### Building the PHAR

```bash
composer compile
```

This creates `build/mcp4joomla.phar`, a self-extracting PHAR archive (~4–8 MB).

### MCP configuration with the PHAR

```json
{
	"mcpServers": {
		"MCP4Joomla": {
			"command": "/usr/bin/php",
			"args": [
				"/path/to/mcp4joomla.phar",
				"server"
			],
			"env": {
				"JOOMLA_BASE_URL": "https://www.example.com",
				"BEARER_TOKEN": "your_joomla_api_token"
			}
		}
	}
}
```

All command line options (`--debug`, `--categories`, `--non-destructive`, etc.) work the same as with the source installation.

### Log file location

When running from the PHAR, logs are written to `log/debug-DATE.log` in your **current working directory** (instead of relative to the project source). You can override this with `--log=/path/to/file.log`.

### Extraction cache

On first run, the PHAR extracts its contents to a temporary directory under `sys_get_temp_dir()` (e.g. `/tmp/mcp4joomla-<hash>`). Subsequent runs reuse the cached extraction as long as the PHAR file hasn't changed. To force a fresh extraction, delete the cached directory.

## Using with Docker

You can run MCP4Joomla in a Docker container without installing PHP or Composer locally.

### Building the image

```bash
docker build -t mcp4joomla .
```

### MCP configuration with Docker

```json
{
	"mcpServers": {
		"MCP4Joomla": {
			"command": "docker",
			"args": [
				"run", "-i", "--rm",
				"-e", "JOOMLA_BASE_URL=https://www.example.com",
				"-e", "BEARER_TOKEN=your_joomla_api_token",
				"mcp4joomla",
				"server"
			]
		}
	}
}
```

The `-i` flag is required for stdio transport. `--rm` removes the container when it exits.

All command line options (`--debug`, `--categories`, `--non-destructive`, etc.) can be appended after `server`:

```json
"args": ["run", "-i", "--rm", "-e", "JOOMLA_BASE_URL=...", "-e", "BEARER_TOKEN=...", "mcp4joomla", "server", "--categories=Content,Tags", "--debug"]
```

### Listing tools

The `list-tools` command does not require environment variables:

```bash
docker run --rm mcp4joomla list-tools
```

### Persisting logs

By default, logs are written inside the container and lost when it exits. To persist them, mount a volume:

```json
"args": ["run", "-i", "--rm", "-v", "/path/to/logs:/app/log", "-e", "JOOMLA_BASE_URL=...", "-e", "BEARER_TOKEN=...", "mcp4joomla", "server"]
```

To disable logging entirely, pass `--log=/dev/null`.

## Extending with custom tools

You can add your own MCP tools by placing PHP files in the `user_code/` directory. Any class with `#[McpTool]` attributes will be auto-discovered alongside the built-in tools — no Composer changes or registration needed.

### Creating a custom tool

1. Create a PHP file in the `user_code/` directory (subdirectories are supported).
2. Add `declare(strict_types=1)` and any `use` statements you need.
3. Create a class with one or more public methods annotated with `#[McpTool]`.
4. Access the DI container via `Factory::getContainer()` for services like `http`, `log`, `env`, and `input`.
5. Optionally use the utility traits (`AutoLoggingTrait`, `HandleJoomlaAPIErrorTrait`, etc.).

### Example tool

```php
<?php
declare(strict_types=1);

use Dionysopoulos\Mcp4Joomla\Container\Factory;
use Dionysopoulos\Mcp4Joomla\Utility\AutoLoggingTrait;
use PhpMcp\Schema\ToolAnnotations;
use PhpMcp\Server\Attributes\McpTool;

class MyCustomTool
{
    use AutoLoggingTrait;

    #[McpTool(
        name: 'my_custom_tool',
        description: 'Does something useful',
        annotations: new ToolAnnotations(
            readOnlyHint: true,
            destructiveHint: false,
            idempotentHint: true,
        ),
    )]
    public function doSomething(string $param = 'default'): string
    {
        $this->autologMCPTool();

        $log = Factory::getContainer()->get('log');
        $log->debug("My custom tool called with: {$param}");

        return "Result: {$param}";
    }
}
```

### Available DI container services

| Service | Type | Description |
|---------|------|-------------|
| `http` | `HttpDecorator` | Joomla HTTP client with automatic auth headers. Use `$http->getUri('v1/...')` for API URLs. |
| `log` | `LoggerInterface` | Monolog logger for debug/info/error messages. |
| `env` | `array` | Environment variables (`JOOMLA_BASE_URL`, `BEARER_TOKEN`). |
| `input` | `OptResult` | Parsed CLI input (command line options). |

### Available utility traits

| Trait | Description |
|-------|-------------|
| `AutoLoggingTrait` | Call `$this->autologMCPTool()` to automatically log tool invocations with arguments. |
| `HandleJoomlaAPIErrorTrait` | Parse Joomla API error responses and throw exceptions. |
| `GetDataFromResponseTrait` | Extract and validate JSON:API response data. |
| `ArticleTextTrait` | Convert Markdown to HTML via CommonMark. |
| `TitleToAliasTrait` | Generate URL-safe slugs from titles. |

### User code filtering

User code tools are always discovered regardless of `--categories`, `--no-ats` and `--no-paddle`, but they **are** subject to `--tools`, `--non-destructive`, and `--no-schema` filtering.

The `list-tools` command shows user code tools under a "UserCode" heading.

### Docker usage

Mount your `user_code/` directory into the container:

```json
"args": ["run", "-i", "--rm", "-v", "/path/to/user_code:/app/user_code", "-e", "JOOMLA_BASE_URL=...", "-e", "BEARER_TOKEN=...", "mcp4joomla", "server"]
```

### PHAR usage

Place the `user_code/` directory in the same directory where you run the PHAR file (i.e. your current working directory).

## Provided MCP tools

For a full list of provided MCP tools, and the up-to-date roadmap please refer to the [`http/README.md`](http/README.md) file.

## Logging

By default, MCP4Joomla logs to the file `log/debug-DATE.log` file relative to its path, where `DATE` is the current date in YYYY-MM-DD format. You can change this by specifying the `--log=/path/to/your/log_file.log` argument when running the MCP server.

By default, MCP4Joomla logs only information messages (e.g. which tool was called) and errors. To log all parameters sent to it by the LLM, and the exact request data sent and response data received, you need to enable debug mode by adding the `--debug` argument when running the MCP server.

> [!IMPORTANT]  
> Issues cannot be responded to without a log file with the debug mode enabled. You must replace your Joomla! API token, and the update token if you used the `joomlaupdate` tools, in the log file with a placeholder value before submitting an issue.

## Security and safety

**With great power comes great responsibility.**

You can use this MCP server to run any command available in the core Joomla API (`webservices`) plugins. This includes commands which retrieve information from your site, as well as commands _which allow you to modify your site_.

> [!CAUTION]
> MCP servers like MCP4Joomla are extremely powerful and can do serious damage to your Joomla installation if an LLM makes a mistake. Bear in mind that LLMs are experimental technology which can and does make serious mistakes, _quite often_. Use this MCP server at your own risk. I very strongly recommend you to validate the commands your LLM says it will use. Please refer to the documentation of your LLM user interface for more information on how to do this.

As far as security goes, this MCP server requires you to configure it with a Joomla API token for a Super User account, and your site's URL. This information should be kept secret at all times.

A common threat model for MCP servers is that they are exposed to the internet, so that LLMs can be used to access them. This is not a problem for MCP4Joomla, as it is running on your local machine, and is not exposed to the internet. While this is limiting for some scenarios, it is not a problem for most LLMs, and it offers a great deal of security by virtue of the fact that the MCP server can not be exposed to the internet.

### Prompt injection and secret exfiltration protection

A subtler threat is **prompt injection**: malicious content on your Joomla site (e.g. a crafted article body or user-supplied field) tricks the LLM into passing a sensitive value — such as your API token or another credential — as a parameter to a write tool (create, update, delete). If successful, that secret would be written into your site's content and become publicly visible.

MCP4Joomla guards against this automatically. Before any write-tool call is dispatched to the Joomla API, every input parameter is inspected for known secrets. If a secret is found anywhere in the inputs the call is rejected immediately and the LLM receives an error message instead.

**What is protected by default:**

* The `BEARER_TOKEN` (your Joomla API token) is always included in the blocklist, with no extra configuration required.

**Adding further secrets via `--forbidden`:**

Use the `--forbidden=SECRET` command-line option to add additional values that must never appear in write-tool parameters. Repeat the option for each secret:

```bash
php mcp4joomla.php server \
  --forbidden=ghp_MyGitHubToken \
  --forbidden=MyFTPPassword \
  --forbidden=AnotherSecret
```

Or in your MCP configuration:

```json
{
	"mcpServers": {
		"MCP4Joomla": {
			"command": "/usr/bin/php",
			"args": [
				"/path/to/joomla-mcp-php/mcp4joomla.php",
				"server",
				"--forbidden=ghp_MyGitHubToken",
				"--forbidden=MyFTPPassword"
			],
			"env": {
				"JOOMLA_BASE_URL": "https://www.example.com",
				"BEARER_TOKEN": "your_joomla_api_token"
			}
		}
	}
}
```

Good candidates for `--forbidden` include any credential that the LLM could theoretically have seen in the conversation: GitHub personal access tokens, (S)FTP passwords, database passwords, other API keys, or SSH private keys.

> [!NOTE]
> The check is a substring match: if the secret appears *anywhere inside* a parameter value the call is blocked. Read-only tools (those exposed even with `--non-destructive`) are not subject to this check, since they cannot write data to your site.

## Kudos

This project could not have been possible without the following resources:

* [PHP MCP project](https://github.com/php-mcp/server)
* [Third party Joomla API documentation](https://www.postman.com/mralexandrelise/alex-api-public-workspace) (because digging through the `webservices` plugins code is NOT a great way to start, but it's definitely required to get the details not fully documented in this link).

## Copyright statement

MCP4Joomla – An MCP server for Joomla 5 and later, written in PHP.
Copyright (C) 2025–2027  Nicholas K. Dionysopoulos

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU Affero General Public License as published
by the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU Affero General Public License for more details.

You should have received a copy of the GNU Affero General Public License
along with this program.  If not, see <https://www.gnu.org/licenses/>.
