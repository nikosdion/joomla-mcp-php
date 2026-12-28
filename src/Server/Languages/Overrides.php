<?php
/**
 * @package       joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license       AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Server\Languages;

use Dionysopoulos\Mcp4Joomla\Container\Factory;
use Dionysopoulos\Mcp4Joomla\Utility\AutoLoggingTrait;
use Dionysopoulos\Mcp4Joomla\Utility\GetDataFromResponseTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HandleJoomlaAPIErrorTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HttpDecorator;
use Dionysopoulos\Mcp4Joomla\Utility\VarToLogTrait;
use PhpMcp\Schema\ToolAnnotations;
use PhpMcp\Server\Attributes\McpTool;
use PhpMcp\Server\Attributes\Schema;

/**
 * MCP elements for Joomla! language override management
 */
class Overrides
{
	use HandleJoomlaAPIErrorTrait;
	use GetDataFromResponseTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;

	/**
	 * The page size which gets every override.
	 */
	private const ALL = 1000000;

	/**
	 * When Joomla answered our last change, in nanoseconds of the monotonic clock. Null before the first one.
	 */
	private static ?int $lastChange = null;

	// =========================================================================
	// Site language overrides
	//
	// Read only. Joomla's API saves a new or changed site override as an administrator override, and it answers every
	// request to delete one with an error.
	// =========================================================================

	#[McpTool(
		name: 'languages_overrides_site_list',
		description: 'List site language overrides for a given language. Joomla\'s API cannot create, change or delete them.',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listSiteOverrides(
		#[Schema(description: 'The language code, e.g. "en-GB"')]
		string $language,
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/languages/overrides/site/' . $language);

		if ($pageLimit !== null)
		{
			$uri->setVar('page[limit]', $pageLimit);
		}

		if ($pageOffset !== null)
		{
			$uri->setVar('page[offset]', $pageOffset);
		}

		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'overrides');
	}

	#[McpTool(
		name: 'languages_overrides_site_read',
		description: 'Retrieve a specific site language override. Joomla\'s API cannot create, change or delete it.',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readSiteOverride(
		#[Schema(description: 'The language code, e.g. "en-GB"')]
		string $language,
		#[Schema(description: 'The language constant key')]
		string $key
	)
	{
		$this->autologMCPTool();

		$overrides = $this->listSiteOverrides($language, pageLimit: self::ALL)->data;

		return (object) ['data' => $this->findOverride($overrides, $language, $key)];
	}

	// =========================================================================
	// Administrator language overrides
	// =========================================================================

	#[McpTool(
		name: 'languages_overrides_admin_list',
		description: 'List administrator language overrides for a given language',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listAdminOverrides(
		#[Schema(description: 'The language code, e.g. "en-GB"')]
		string $language,
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/languages/overrides/administrator/' . $language);

		if ($pageLimit !== null)
		{
			$uri->setVar('page[limit]', $pageLimit);
		}

		if ($pageOffset !== null)
		{
			$uri->setVar('page[offset]', $pageOffset);
		}

		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'overrides');
	}

	#[McpTool(
		name: 'languages_overrides_admin_read',
		description: 'Retrieve a specific administrator language override',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readAdminOverride(
		#[Schema(description: 'The language code, e.g. "en-GB"')]
		string $language,
		#[Schema(description: 'The language constant key')]
		string $key
	)
	{
		$this->autologMCPTool();

		$overrides = $this->listAdminOverrides($language, pageLimit: self::ALL)->data;

		return (object) ['data' => $this->findOverride($overrides, $language, $key)];
	}

	#[McpTool(
		name: 'languages_overrides_admin_create',
		description: 'Create a new administrator language override. Joomla\'s API cannot delete it again; it can only be changed.'
	)]
	public function createAdminOverride(
		#[Schema(description: 'The language code, e.g. "en-GB"')]
		string $language,
		#[Schema(description: 'The language constant key')]
		string $key,
		#[Schema(description: 'The override value')]
		string $value
	)
	{
		$this->autologMCPTool();

		return $this->saveAdminOverride($language, ['key' => $key, 'override' => $value]);
	}

	#[McpTool(
		name: 'languages_overrides_admin_update',
		description: 'Update an existing administrator language override',
		annotations: new ToolAnnotations(idempotentHint: true)
	)]
	public function updateAdminOverride(
		#[Schema(description: 'The language code, e.g. "en-GB"')]
		string $language,
		#[Schema(description: 'The language constant key')]
		string $key,
		#[Schema(description: 'The new override value')]
		string $value
	)
	{
		$this->autologMCPTool();

		$this->findOverride($this->listAdminOverrides($language, pageLimit: self::ALL)->data, $language, $key);

		// Joomla answers every PATCH with an error. It changes the override whose key is the "id" in a POST.
		return $this->saveAdminOverride($language, ['id' => $key, 'key' => $key, 'override' => $value]);
	}

	/**
	 * Finds an override in a list of them.
	 *
	 * We cannot ask Joomla for a single one: it takes the first number in the key, if there is one, for the whole key, and
	 * it returns an empty override instead of an error when it does not find it.
	 *
	 * @param   object[]  $overrides
	 *
	 * @throws  \RuntimeException  When it is not there
	 */
	private function findOverride(array $overrides, string $language, string $key): object
	{
		foreach ($overrides as $override)
		{
			if ($override->id === $key)
			{
				return $override;
			}
		}

		throw new \RuntimeException(sprintf('There is no override of %s in %s.', $key, $language));
	}

	/**
	 * Saves an administrator override. Every change goes through here.
	 *
	 * Joomla 6 caches the overrides it reads under the time of the file, in whole seconds, and saves what it has in the
	 * cache plus the change. A second change in the same second makes it lose the first one, so we wait that second out.
	 */
	private function saveAdminOverride(string $language, array $postData): object
	{
		if (self::$lastChange !== null)
		{
			usleep(max(0, intdiv(self::$lastChange + 1_000_000_000 - hrtime(true), 1000) + 1));
		}

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/languages/overrides/administrator/' . $language);

		try
		{
			$response = $http->post($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);
		}
		finally
		{
			self::$lastChange = hrtime(true);
		}

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'overrides');
	}

	// =========================================================================
	// Language override search
	// =========================================================================

	#[McpTool(
		name: 'languages_overrides_search',
		description: 'Search the language strings of the Joomla administrator, to find the key to override. Searches a copy which languages_overrides_cache_refresh makes; use that first. Returns up to 10 strings.',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function searchOverrides(
		#[Schema(description: 'The text to search for', minLength: 1)]
		string $searchString,
		#[Schema(description: 'Where to search: "constant" for the language keys, "value" for the translated text', enum: ['constant', 'value'])]
		string $searchType = 'value'
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/languages/overrides/search');
		$response = $http->post(
			$uri->toString(),
			json_encode(['searchstring' => $searchString, 'searchtype' => $searchType]),
			['Content-Type' => 'application/json']
		);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'strings');
	}

	#[McpTool(
		name: 'languages_overrides_cache_refresh',
		description: 'Refresh the copy of the language strings which languages_overrides_search searches'
	)]
	public function refreshCache(): bool
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/languages/overrides/search/cache/refresh');

		$response = $http->post($uri->toString(), '', ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		// The reply is empty.
		return true;
	}
}
