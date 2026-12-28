# Adding MCP tools and the Joomla API integration pattern

Moved from `AGENTS.md`. The server lives under `src/Server/`; tools are auto-discovered.

### Adding New MCP Tools

1. Create a class under `src/Server/` (mirroring Joomla component structure, e.g., `Content/Articles.php`)
2. Add `#[McpTool]` attributes to public methods
3. Use the utility traits for common functionality
4. Access the DI container via `Factory::getContainer()` to get `http` and `log` services
5. Tools are auto-discovered — no registration needed

### Joomla API Integration Pattern

All Joomla API calls follow this pattern:
```php
$http = Factory::getContainer()->get('http');
$uri = $http->getUri('v1/content/articles');  // builds full API URL
$response = $http->get($uri);
$this->handlePossibleJoomlaAPIError($response);
return $this->getDataFromResponse($response, 'articles');
```

The API uses JSON:API format (`application/vnd.api+json`).

### Create tools must work with only their required arguments

When an optional argument is left out, send a neutral default for every database column which is `NOT NULL` without a
default value (look in Joomla's `installation/sql/mysql/`), even if the tool has no argument for that column. For a group
of parameters, such as `params`, send at least one field of Joomla's form with an empty value, not an empty object.

**Why:** Joomla's database connection is in strict mode, so creating the record fails with "Field … doesn't have a default
value". The API does not apply the defaults of Joomla's forms, and Joomla's form filter drops an empty group altogether.

**How to apply:** `Newsfeeds/Feeds.php` is an example. Add a row to `tests/integration/src/CreateToolsTest.php`.

### Arguments which hold a JSON object

Declare them as `array|string`, or `array|string|null` if they are optional, and read them with
`normaliseJsonObjectInput()`. `ToolSchemaGenerator` then publishes a schema which accepts an object, a string, and
an empty list.

**Why:** the library's own generator only describes the array, as a list, and its server then refuses both objects
and strings. An empty JSON object has already become an empty list when the server validates it.
