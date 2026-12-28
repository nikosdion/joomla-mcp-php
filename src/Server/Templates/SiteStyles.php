<?php
/**
 * @package       joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license       AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Server\Templates;

use Dionysopoulos\Mcp4Joomla\Container\Factory;
use Dionysopoulos\Mcp4Joomla\Utility\AutoLoggingTrait;
use Dionysopoulos\Mcp4Joomla\Utility\GetDataFromResponseTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HandleJoomlaAPIErrorTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HttpDecorator;
use Dionysopoulos\Mcp4Joomla\Utility\JsonInputCompatibilityTrait;
use Dionysopoulos\Mcp4Joomla\Utility\ReadMergeUpdateTrait;
use Dionysopoulos\Mcp4Joomla\Utility\TemplateStyleParamsTrait;
use Dionysopoulos\Mcp4Joomla\Utility\VarToLogTrait;
use PhpMcp\Schema\ToolAnnotations;
use PhpMcp\Server\Attributes\McpTool;
use PhpMcp\Server\Attributes\Schema;

/**
 * MCP elements for Joomla! site template style management
 */
class SiteStyles
{
	use HandleJoomlaAPIErrorTrait;
	use GetDataFromResponseTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;
	use ReadMergeUpdateTrait;
	use JsonInputCompatibilityTrait;
	use TemplateStyleParamsTrait;

	#[McpTool(
		name: 'templates_sitestyles_list',
		description: 'List existing site template styles',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listStyles(
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/templates/styles/site');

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

		return $this->getDataFromResponse($response, 'styles');
	}

	#[McpTool(
		name: 'templates_sitestyles_read',
		description: 'Retrieve the information of the specified site template style',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readStyle(
		#[Schema(description: 'The ID of the site template style to retrieve')]
		int $id
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/templates/styles/site/' . $id);
		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'styles');
	}

	#[McpTool(
		name: 'templates_sitestyles_create',
		description: 'Create a new site template style'
	)]
	public function createStyle(
		#[Schema(description: 'The title of the template style')]
		string $title,
		#[Schema(description: 'The template name')]
		string $template,
		#[Schema(description: 'Whether this is the default site template style')]
		?bool $home = false,
		#[Schema(description: 'Template style parameters as a JSON string or object. If left out or empty, they are copied from the first style of the same template.')]
		array|string|null $params = null
	)
	{
		$this->autologMCPTool();

		$postData = [
			'title'    => $title,
			'template' => $template,
			'home'     => $home ? '1' : '0',
			'params'   => $this->normaliseJsonObjectInput($params, 'params'),
		];

		$postData = array_filter($postData, fn($v) => $v !== null);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/templates/styles/site');

		if (empty($postData['params']))
		{
			$postData['params'] = $this->getTemplateParams($http, (string) $uri, $template);
		}

		$response = $http->post($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'styles');
	}

	#[McpTool(
		name: 'templates_sitestyles_update',
		description: 'Update an existing site template style. The menu items which use it keep it, except the ones in the trash: Joomla does not tell us about those.',
		annotations: new ToolAnnotations(idempotentHint: true)
	)]
	public function updateStyle(
		#[Schema(description: 'The ID of the site template style to update')]
		int $id,
		#[Schema(description: 'The title of the template style')]
		?string $title = null,
		#[Schema(description: 'The template name')]
		?string $template = null,
		#[Schema(description: 'Whether this is the default site template style')]
		?bool $home = null,
		#[Schema(description: 'Template style parameters to change, as a JSON string or object. The others keep their value.')]
		array|string|null $params = null
	)
	{
		$this->autologMCPTool();

		$postData = [
			'title'    => $title,
			'template' => $template,
			'home'     => $home,
			'params'   => $this->normaliseJsonObjectInput($params, 'params'),
		];

		$writableFields = array_keys($postData);
		$postData = array_filter($postData, fn($v) => $v !== null);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/templates/styles/site/' . $id);

		$postData = $this->prepareReadMergeUpdatePayload(
			$http, (string) $uri, 'styles', $postData, $writableFields, ['params']
		);

		// Joomla takes the style away from every menu item which is not in this list, even if we do not send one.
		$postData['assigned'] = $this->getMenuItemsWithStyle($http, $id);

		$response = $http->patch($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'styles');
	}

	#[McpTool(
		name: 'templates_sitestyles_delete',
		description: 'Delete a site template style',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deleteStyle(
		#[Schema(description: 'The ID of the site template style to delete')]
		int $id
	): bool
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/templates/styles/site/' . $id);
		$response = $http->delete($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $response->getStatusCode() === 204;
	}

	/**
	 * Returns the IDs of the menu items which use a template style.
	 *
	 * @return  int[]
	 */
	private function getMenuItemsWithStyle(HttpDecorator $http, int $id): array
	{
		$uri    = $http->getUri('v1/menus/site/items');
		$limit  = 1000;
		$offset = 0;
		$items  = [];

		do
		{
			$uri->setVar('page[limit]', $limit);
			$uri->setVar('page[offset]', $offset);
			$response = $http->get($uri->toString());

			$this->handlePossibleJoomlaAPIError($response);

			$page = $this->getDataFromResponse($response, 'items');

			foreach ($page->data as $item)
			{
				if ((int) $item->attributes->template_style_id === $id)
				{
					$items[] = (int) $item->id;
				}
			}

			$offset += $limit;
		} while ($offset < $limit * (int) ($page->meta->{'total-pages'} ?? 1));

		return $items;
	}
}
