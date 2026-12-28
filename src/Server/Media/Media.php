<?php
/**
 * @package       joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license       AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Server\Media;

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
 * MCP elements for Joomla! media management
 */
class Media
{
	use HandleJoomlaAPIErrorTrait;
	use GetDataFromResponseTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;
	use ReadMergeUpdateTrait;

	#[McpTool(
		name: 'media_adapters_list',
		description: 'List available media adapters',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listAdapters()
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/media/adapters');
		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'adapters');
	}

	#[McpTool(
		name: 'media_adapters_read',
		description: 'Retrieve a specific media adapter',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readAdapter(
		#[Schema(description: 'The ID of the media adapter to retrieve')]
		int $id
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/media/adapters/' . $id);
		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'adapters');
	}

	#[McpTool(
		name: 'media_files_list',
		description: 'List media files',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listFiles(
		#[Schema(description: 'The folder to list, e.g. "/banners" together with an adapter, or "local-images:/banners". The default is the top folder of the adapter.')]
		?string $path = null,
		#[Schema(description: 'The media adapter to list, e.g. "local-images" or "local-files"; see media_adapters_list. The default is the one Joomla uses when it is not told, usually "local-files".')]
		?string $adapter = null,
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/media/files');

		if ($adapter !== null)
		{
			$path = $this->addAdapter($adapter, $path ?? '');
		}

		if ($path !== null)
		{
			$this->checkPath($path);
			$uri->setVar('path', $path);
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

		return $this->getDataFromResponse($response, 'media');
	}

	#[McpTool(
		name: 'media_files_read',
		description: 'Retrieve a specific media file',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readFile(
		#[Schema(description: 'Path of the file, with its adapter, e.g. "local-images:/banners/banner.jpg"')]
		string $path
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/media/files/' . $this->encodePath($path));
		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'media');
	}

	#[McpTool(
		name: 'media_files_create',
		description: 'Create a new media file'
	)]
	public function createFile(
		#[Schema(description: 'Destination path for the file, with its adapter, e.g. "local-images:/banners/new.jpg"')]
		string $path,
		#[Schema(description: 'Base64-encoded file content')]
		string $content
	)
	{
		$this->autologMCPTool();
		$this->checkPath($path);

		$postData = [
			'path'    => $path,
			'content' => $content,
		];

		$postData = array_filter($postData, fn($v) => $v !== null);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/media/files');

		$response = $http->post($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'media');
	}

	#[McpTool(
		name: 'media_files_update',
		description: 'Update an existing media file',
		annotations: new ToolAnnotations(idempotentHint: true)
	)]
	public function updateFile(
		#[Schema(description: 'Path of the file to update, with its adapter, e.g. "local-images:/banners/banner.jpg"')]
		string $path,
		#[Schema(description: 'Base64-encoded new file content')]
		string $content
	)
	{
		$this->autologMCPTool();

		$postData = [
			'content' => $content,
		];

		$writableFields = array_keys($postData);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/media/files/' . $this->encodePath($path));

		$postData = $this->prepareReadMergeUpdatePayload($http, (string) $uri, 'media', $postData, $writableFields);

		// Joomla looks for the adapter only here. Without it, it looks for the file in its default adapter.
		$postData['path'] = rawurldecode($path);

		$response = $http->patch($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'media');
	}

	#[McpTool(
		name: 'media_files_delete',
		description: 'Delete a media file',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deleteFile(
		#[Schema(description: 'Path of the file to delete, with its adapter, e.g. "local-images:/banners/banner.jpg"')]
		string $path
	): bool
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/media/files/' . $this->encodePath($path));
		$response = $http->delete($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $response->getStatusCode() === 204;
	}

	/**
	 * Joomla has no parameter for the adapter. It expects it at the start of the path.
	 */
	private function addAdapter(string $adapter, string $path): string
	{
		$adapter = rtrim($adapter, ':/');

		if (!str_contains($path, ':'))
		{
			return $adapter . ':/' . ltrim($path, '/');
		}

		if (!str_starts_with($path, $adapter . ':'))
		{
			throw new \RuntimeException(sprintf('The path “%s” is not in the adapter “%s”.', $path, $adapter));
		}

		return $path;
	}

	/**
	 * Makes a path fit for a URL, whether it is already URL-encoded or not.
	 */
	private function encodePath(string $path): string
	{
		$path = rawurldecode($path);
		$this->checkPath($path);

		return str_replace(['%2F', '%3A'], ['/', ':'], rawurlencode($path));
	}

	/**
	 * Refuses paths which leave their folder. cURL resolves the ".." in an address, so that such a path could reach any part of
	 * the API, including those the user chose not to offer.
	 */
	private function checkPath(string $path): void
	{
		if (array_intersect(preg_split('#[/\\\\]#', $path), ['.', '..']) || preg_match('/[\x00-\x1F\x7F]/', $path))
		{
			throw new \RuntimeException('The path must not have “.” or “..” as the name of a folder, or control characters.');
		}
	}
}
