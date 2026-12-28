<?php
/**
 * @package       joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license       AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Server\ContentHistory;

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
 * MCP elements for Joomla! content history management
 */
class ContentHistory
{
	use HandleJoomlaAPIErrorTrait;
	use GetDataFromResponseTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;

	/** The parts of the API which have a history. */
	private const RESOURCES = ['content/articles', 'banners', 'contacts'];

	#[McpTool(
		name: 'contenthistory_list',
		description: 'List content history versions for a resource item',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listHistory(
		#[Schema(description: 'The resource type', enum: self::RESOURCES)]
		string $resource,
		#[Schema(description: 'The ID of the item to retrieve history for')]
		int $itemId,
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();
		$this->checkResource($resource);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/' . $resource . '/' . $itemId . '/contenthistory');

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

		return $this->getDataFromResponse($response, 'history');
	}

	#[McpTool(
		name: 'contenthistory_keep',
		description: 'Toggle the keep flag of a content history version. Joomla does not delete a version which has it. Returns the version with its new keep_forever value.'
	)]
	public function keepHistory(
		#[Schema(description: 'The resource type', enum: self::RESOURCES)]
		string $resource,
		#[Schema(description: 'The ID of the item')]
		int $itemId,
		#[Schema(description: 'The ID of the content history version')]
		int $versionId
	)
	{
		$this->autologMCPTool();
		$this->checkResource($resource);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$this->getVersion($http, $resource, $itemId, $versionId);

		// This is the ID of the version, not of the item.
		$uri      = $http->getUri('v1/' . $resource . '/' . $versionId . '/contenthistory/keep');
		$response = $http->patch($uri->toString(), '', ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return (object) ['data' => $this->getVersion($http, $resource, $itemId, $versionId)];
	}

	#[McpTool(
		name: 'contenthistory_delete',
		description: 'Delete a content history version. It must not have the keep flag; see contenthistory_keep.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deleteHistory(
		#[Schema(description: 'The resource type', enum: self::RESOURCES)]
		string $resource,
		#[Schema(description: 'The ID of the item')]
		int $itemId,
		#[Schema(description: 'The ID of the content history version to delete')]
		int $versionId
	): bool
	{
		$this->autologMCPTool();
		$this->checkResource($resource);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');

		// Joomla answers that it has deleted such a version, but it has not.
		if ((int) $this->getVersion($http, $resource, $itemId, $versionId)->attributes->keep_forever === 1)
		{
			throw new \RuntimeException(
				'Joomla does not delete a version which has the keep flag. Remove the flag with contenthistory_keep first.'
			);
		}

		// This is the ID of the version, not of the item.
		$uri      = $http->getUri('v1/' . $resource . '/' . $versionId . '/contenthistory');
		$response = $http->delete($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $response->getStatusCode() === 204;
	}

	/**
	 * Returns a version of an item. Joomla itself does not check that the version belongs to the item.
	 */
	private function getVersion(HttpDecorator $http, string $resource, int $itemId, int $versionId): object
	{
		$uri = $http->getUri('v1/' . $resource . '/' . $itemId . '/contenthistory');
		$uri->setVar('page[limit]', 1000);
		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		foreach ($this->getDataFromResponse($response, 'history')->data as $version)
		{
			if ((int) $version->id === $versionId)
			{
				return $version;
			}
		}

		throw new \RuntimeException(sprintf('Item %d of %s has no version %d.', $itemId, $resource, $versionId));
	}

	/**
	 * The resource becomes a part of the address. The schema is not enough: the server can run without checking it.
	 */
	private function checkResource(string $resource): void
	{
		if (!in_array($resource, self::RESOURCES, true))
		{
			throw new \RuntimeException('The resource must be one of: ' . implode(', ', self::RESOURCES));
		}
	}
}
