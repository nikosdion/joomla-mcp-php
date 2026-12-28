<?php
/**
 * @package       joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license       AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Server\Plugins;

use Dionysopoulos\Mcp4Joomla\Container\Factory;
use Dionysopoulos\Mcp4Joomla\Utility\AutoLoggingTrait;
use Dionysopoulos\Mcp4Joomla\Utility\GetDataFromResponseTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HandleJoomlaAPIErrorTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HttpDecorator;
use Dionysopoulos\Mcp4Joomla\Utility\ReadMergeUpdateTrait;
use Dionysopoulos\Mcp4Joomla\Utility\VarToLogTrait;
use PhpMcp\Schema\ToolAnnotations;
use PhpMcp\Server\Attributes\McpTool;
use PhpMcp\Server\Attributes\Schema;

/**
 * MCP elements for Joomla! plugin management
 */
class Plugins
{
	use HandleJoomlaAPIErrorTrait;
	use GetDataFromResponseTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;
	use ReadMergeUpdateTrait;

	#[McpTool(
		name: 'plugins_list',
		description: 'List existing plugins',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listPlugins(
		#[Schema(description: 'Search plugins by name')]
		?string $filterSearch = null,
		#[Schema(description: 'Filter by enabled state: 0=disabled, 1=enabled', enum: [0, 1])]
		?int $filterState = null,
		#[Schema(description: 'Filter by plugin group (folder)')]
		?string $filterFolder = null,
		#[Schema(description: 'Filter by plugin element name')]
		?string $filterElement = null,
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/plugins');

		if ($filterSearch !== null)
		{
			$uri->setVar('filter[search]', $filterSearch);
		}

		if ($filterState !== null)
		{
			$uri->setVar('filter[status]', $filterState);
		}

		if ($filterFolder !== null)
		{
			$uri->setVar('filter[type]', $filterFolder);
		}

		if ($filterElement !== null)
		{
			$uri->setVar('filter[element]', $filterElement);
		}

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

		return $this->getDataFromResponse($response, 'plugins');
	}

	#[McpTool(
		name: 'plugins_read',
		description: 'Retrieve the information of the specified plugin',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readPlugin(
		#[Schema(description: 'The ID of the plugin to retrieve')]
		int $id
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/plugins/' . $id);
		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'plugins');
	}

	#[McpTool(
		name: 'plugins_update',
		description: 'Enable, disable or reorder an existing plugin, or change its access level. The Joomla API cannot change the options of a plugin, and cannot change a plugin with required options at all.',
		annotations: new ToolAnnotations(idempotentHint: true)
	)]
	public function updatePlugin(
		#[Schema(description: 'The ID of the plugin to update')]
		int $id,
		#[Schema(description: 'Enable or disable the plugin: 0=disabled, 1=enabled', enum: [0, 1])]
		?int $enabled = null,
		#[Schema(description: 'The viewing access level for the plugin')]
		?int $access = null,
		#[Schema(description: 'The ordering of the plugin within its group')]
		?int $ordering = null
	)
	{
		$this->autologMCPTool();

		$postData = [
			'enabled'  => $enabled,
			'access'   => $access,
			'ordering' => $ordering,
		];

		$writableFields = array_keys($postData);
		$postData = array_filter($postData, fn($v) => $v !== null);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/plugins/' . $id);

		$postData = $this->prepareReadMergeUpdatePayload($http, (string) $uri, 'plugins', $postData, $writableFields);

		$response = $http->patch($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		try
		{
			$this->handlePossibleJoomlaAPIError($response);
		}
		catch (\RuntimeException $e)
		{
			if ($response->getStatusCode() !== 400)
			{
				throw $e;
			}

			// Joomla checks the options without their stored values, and refuses to be sent any.
			throw new \RuntimeException(sprintf(
				'Nothing was changed. The Joomla API cannot change a plugin with required options. Change it in the administrator of the site instead. Joomla said: %s',
				$e->getMessage()
			), $e->getCode(), $e);
		}

		return $this->getDataFromResponse($response, 'plugins');
	}
}
