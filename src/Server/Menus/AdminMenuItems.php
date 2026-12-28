<?php
/**
 * @package       joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license       AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Server\Menus;

use Dionysopoulos\Mcp4Joomla\Container\Factory;
use Dionysopoulos\Mcp4Joomla\Utility\AliasMenuItemTrait;
use Dionysopoulos\Mcp4Joomla\Utility\AutoLoggingTrait;
use Dionysopoulos\Mcp4Joomla\Utility\GetDataFromResponseTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HandleJoomlaAPIErrorTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HttpDecorator;
use Dionysopoulos\Mcp4Joomla\Utility\JsonInputCompatibilityTrait;
use Dionysopoulos\Mcp4Joomla\Utility\ReadMergeUpdateTrait;
use Dionysopoulos\Mcp4Joomla\Utility\TitleToAliasTrait;
use Dionysopoulos\Mcp4Joomla\Utility\VarToLogTrait;
use PhpMcp\Schema\ToolAnnotations;
use PhpMcp\Server\Attributes\McpTool;
use PhpMcp\Server\Attributes\Schema;

/**
 * MCP elements for Joomla! administrator menu items management
 */
class AdminMenuItems
{
	use HandleJoomlaAPIErrorTrait;
	use GetDataFromResponseTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;
	use AliasMenuItemTrait;
	use JsonInputCompatibilityTrait;
	use TitleToAliasTrait;
	use ReadMergeUpdateTrait;

	#[McpTool(
		name: 'menus_adminitems_list',
		description: 'List existing administrator menu items',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listMenuItems(
		#[Schema(description: 'Filter by menu type identifier')]
		?string $filterMenutype = null,
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/menus/administrator/items');

		if ($filterMenutype !== null)
		{
			$uri->setVar('filter[menutype]', $filterMenutype);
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

		return $this->getDataFromResponse($response, 'items');
	}

	#[McpTool(
		name: 'menus_adminitems_read',
		description: 'Retrieve the information of the specified administrator menu item',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readMenuItem(
		#[Schema(description: 'The ID of the menu item to retrieve')]
		int $id
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/menus/administrator/items/' . $id);
		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'items');
	}

	#[McpTool(
		name: 'menus_adminitems_create',
		description: 'Create a new administrator menu item'
	)]
	public function createMenuItem(
		#[Schema(description: 'Menu item title', minLength: 1, maxLength: 255)]
		string $title,
		#[Schema(description: 'Menu type identifier this item belongs to', minLength: 1)]
		string $menutype,
		#[Schema(description: 'Menu item type: "component", "url", "alias", "heading", "separator" or "container"')]
		string $type,
		#[Schema(description: 'The link URL for the menu item. Leave it empty for the types "alias", "heading" and "separator".')]
		string $link,
		#[Schema(description: 'URL slug for the menu item', pattern: '^[a-z0-9-_]+$')]
		?string $alias = null,
		#[Schema(description: 'Parent menu item ID, 1 for root')]
		?int $parentId = 1,
		#[Schema(
			description: 'Publish state: 0=unpublished, 1=published, 2=archived, -2=trashed',
			enum: [0, 1, 2, -2]
		)]
		int $published = 1,
		#[Schema(description: 'The Joomla! viewing access level for the menu item')]
		?int $access = null,
		#[Schema(description: 'Language code for the menu item, or "*" for all languages')]
		string $language = '*',
		#[Schema(description: 'The component ID associated with this menu item')]
		?int $componentId = null,
		#[Schema(description: 'Optional note for the menu item')]
		?string $note = null,
		#[Schema(description: 'An array of tag IDs to associate with the menu item', items: ['type' => 'integer'], minItems: 0, uniqueItems: true)]
		?array $tags = null,
		#[Schema(description: 'Browser navigation: 0=same window, 1=new window', enum: ['0', '1'])]
		?string $browserNav = null,
		#[Schema(description: 'Whether this menu item is the home page')]
		?bool $home = null,
		#[Schema(description: 'Request parameters for component menu items, e.g. {"id": 5} to target a Single Article or Single Category. Corresponds to the request[] fields Joomla requires when type=component.', type: 'object', additionalProperties: true)]
		?array $request = null,
		#[Schema(description: 'Options of the menu item, as a JSON string or object. A menu item of the type "alias" needs {"aliasoptions": 101}, where 101 is the ID of the menu item it points to.')]
		array|string|null $params = null
	)
	{
		$this->autologMCPTool();

		$postData = [
			'title'        => $title,
			'alias'        => $alias ?: $this->titleToAlias($title),
			'menutype'     => $menutype,
			'type'         => $type,
			'link'         => $link,
			'parent_id'    => $parentId,
			'published'    => $published,
			'access'       => $access ?? 1,
			'language'     => $language,
			'component_id' => $componentId,
			'note'         => $note,
			'tags'         => $tags,
			'browserNav'   => $browserNav,
			'home'         => $home,
			'request'      => $request,
			'params'       => $this->normaliseJsonObjectInput($params, 'params'),
		];

		$postData = array_filter($postData, fn($v) => $v !== null);
		$postData = $this->prepareAliasMenuItem($postData);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/menus/administrator/items');

		$response = $http->post($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'items');
	}

	#[McpTool(
		name: 'menus_adminitems_update',
		description: 'Update an existing administrator menu item',
		annotations: new ToolAnnotations(idempotentHint: true)
	)]
	public function updateMenuItem(
		#[Schema(description: 'The ID of the menu item to modify')]
		int $id,
		#[Schema(description: 'Menu item title', minLength: 1, maxLength: 255)]
		?string $title = null,
		#[Schema(description: 'URL slug for the menu item', pattern: '^[a-z0-9-_]+$')]
		?string $alias = null,
		#[Schema(description: 'Menu type identifier this item belongs to')]
		?string $menutype = null,
		#[Schema(description: 'Menu item type: "component", "url", "alias", "heading", "separator" or "container"')]
		?string $type = null,
		#[Schema(description: 'The link URL for the menu item. Leave it empty for the types "alias", "heading" and "separator".')]
		?string $link = null,
		#[Schema(description: 'Parent menu item ID, 1 for root')]
		?int $parentId = null,
		#[Schema(
			description: 'Publish state: 0=unpublished, 1=published, 2=archived, -2=trashed',
			enum: [null, 0, 1, 2, -2]
		)]
		?int $published = null,
		#[Schema(description: 'The Joomla! viewing access level for the menu item')]
		?int $access = null,
		#[Schema(description: 'Language code for the menu item, or "*" for all languages')]
		?string $language = null,
		#[Schema(description: 'The component ID associated with this menu item')]
		?int $componentId = null,
		#[Schema(description: 'Optional note for the menu item')]
		?string $note = null,
		#[Schema(description: 'An array of tag IDs to associate with the menu item', items: ['type' => 'integer'], minItems: 0, uniqueItems: true)]
		?array $tags = null,
		#[Schema(description: 'Browser navigation: 0=same window, 1=new window', enum: ['0', '1'])]
		?string $browserNav = null,
		#[Schema(description: 'Whether this menu item is the home page')]
		?bool $home = null,
		#[Schema(description: 'Request parameters for component menu items, e.g. {"id": 5} to target a Single Article or Single Category. Corresponds to the request[] fields Joomla requires when type=component.', type: 'object', additionalProperties: true)]
		?array $request = null,
		#[Schema(description: 'Options of the menu item to change, as a JSON string or object. The others keep their value. A menu item of the type "alias" needs {"aliasoptions": 101}, where 101 is the ID of the menu item it points to.')]
		array|string|null $params = null
	)
	{
		$this->autologMCPTool();

		$postData = [
			'title'        => $title,
			'alias'        => $alias,
			'menutype'     => $menutype,
			'type'         => $type,
			'link'         => $link,
			'parent_id'    => $parentId,
			'published'    => $published,
			'access'       => $access,
			'language'     => $language,
			'component_id' => $componentId,
			'note'         => $note,
			'tags'         => $tags,
			'browserNav'   => $browserNav,
			'home'         => $home,
			'request'      => $request,
			'params'       => $this->normaliseJsonObjectInput($params, 'params'),
		];

		$writableFields = array_keys($postData);
		$postData = array_filter($postData, fn($v) => $v !== null);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/menus/administrator/items/' . $id);

		$postData = $this->prepareReadMergeUpdatePayload(
			$http, (string) $uri, 'items', $postData, $writableFields, ['params']
		);
		$postData = $this->prepareAliasMenuItem($postData);

		$response = $http->patch($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'items');
	}

	#[McpTool(
		name: 'menus_adminitems_delete',
		description: 'Permanently deletes an administrator menu item.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deleteMenuItem(
		#[Schema(description: 'The ID of the menu item to delete')]
		int $id
	): bool
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/menus/administrator/items/' . $id);
		$response = $http->delete($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $response->getStatusCode() === 204;
	}

	#[McpTool(
		name: 'menus_adminitems_types',
		description: 'List available menu item types for administrator menus',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listMenuItemTypes()
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/menus/administrator/items/types');
		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, null);
	}
}
