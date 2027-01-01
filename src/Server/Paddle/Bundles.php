<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Server\Paddle;

use Dionysopoulos\Mcp4Joomla\Utility\AutoLoggingTrait;
use Dionysopoulos\Mcp4Joomla\Utility\PaddleRequestTrait;
use Dionysopoulos\Mcp4Joomla\Utility\TitleToAliasTrait;
use Dionysopoulos\Mcp4Joomla\Utility\VarToLogTrait;
use PhpMcp\Schema\ToolAnnotations;
use PhpMcp\Server\Attributes\McpTool;
use PhpMcp\Server\Attributes\Schema;

/**
 * Bundles of products of Paddle Integration (com_paddle), which only exists on Akeeba's own site.
 */
class Bundles
{
	use PaddleRequestTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;
	use TitleToAliasTrait;

	#[McpTool(
		name: 'paddle_bundles_list',
		description: 'Paddle Integration (Akeeba\'s own site only): list the bundles of products for sale',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listBundles(
		#[Schema(description: 'Search the title and description. Start it with "id:" for a bundle ID.')]
		?string $filterSearch = null,
		#[Schema(description: 'Filter by state: 1 = enabled, 0 = disabled', enum: [null, 0, 1])]
		?int $filterEnabled = null,
		#[Schema(description: 'Field to order results by', enum: [null, 'id', 'title', 'ordering'])]
		?string $orderBy = null,
		#[Schema(description: 'Sort direction', enum: [null, 'ASC', 'DESC'])]
		?string $orderDirection = null,
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		return $this->paddleList(
			'bundles',
			[
				'search'  => $filterSearch,
				'enabled' => $filterEnabled,
			],
			$orderBy, $orderDirection, $pageLimit, $pageOffset
		);
	}

	#[McpTool(
		name: 'paddle_bundles_read',
		description: 'Paddle Integration (Akeeba\'s own site only): read a bundle of products',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readBundle(
		#[Schema(description: 'The ID of the bundle to read', minimum: 1)]
		int $id
	)
	{
		$this->autologMCPTool();

		return $this->paddleGet('bundles/' . $id, 'bundles');
	}

	#[McpTool(
		name: 'paddle_bundles_create',
		description: 'Paddle Integration (Akeeba\'s own site only): create a bundle of products',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function createBundle(
		#[Schema(description: 'The title of the bundle', minLength: 1)]
		string $title,
		#[Schema(description: 'The alias of the bundle, used in URLs. The default is made from the title.')]
		?string $slug = null,
		#[Schema(description: 'The path or URL of the bundle\'s image')]
		string $image = '',
		#[Schema(description: 'The description, as HTML')]
		?string $description = null,
		#[Schema(description: 'The IDs of the products in the bundle. Replaces the current ones.', items: ['type' => 'integer'])]
		?array $products = null,
		#[Schema(description: '1 = enabled, 0 = disabled', enum: [0, 1])]
		int $enabled = 1,
		#[Schema(description: 'The position of the bundle in lists')]
		?int $ordering = null
	)
	{
		$this->autologMCPTool();

		return $this->paddleSend('post', 'bundles', 'bundles', [
			'title'       => $title,
			'slug'        => $slug ?? $this->titleToAlias($title),
			'image'       => $image,
			'description' => $description,
			'products'    => $products,
			'enabled'     => $enabled,
			'ordering'    => $ordering,
		]);
	}

	#[McpTool(
		name: 'paddle_bundles_update',
		description: 'Paddle Integration (Akeeba\'s own site only): change a bundle of products. What is left out stays as it is.',
		annotations: new ToolAnnotations(idempotentHint: true)
	)]
	public function updateBundle(
		#[Schema(description: 'The ID of the bundle to change', minimum: 1)]
		int $id,
		#[Schema(description: 'The new title', minLength: 1)]
		?string $title = null,
		#[Schema(description: 'The new alias, used in URLs', minLength: 1)]
		?string $slug = null,
		#[Schema(description: 'The new path or URL of the bundle\'s image')]
		?string $image = null,
		#[Schema(description: 'The description, as HTML')]
		?string $description = null,
		#[Schema(description: 'The IDs of the products in the bundle. Replaces the current ones.', items: ['type' => 'integer'])]
		?array $products = null,
		#[Schema(description: '1 = enabled, 0 = disabled', enum: [null, 0, 1])]
		?int $enabled = null,
		#[Schema(description: 'The position of the bundle in lists')]
		?int $ordering = null
	)
	{
		$this->autologMCPTool();

		return $this->paddleSend('patch', 'bundles/' . $id, 'bundles', [
			'title'       => $title,
			'slug'        => $slug,
			'image'       => $image,
			'description' => $description,
			'products'    => $products,
			'enabled'     => $enabled,
			'ordering'    => $ordering,
		]);
	}

	#[McpTool(
		name: 'paddle_bundles_delete',
		description: 'Paddle Integration (Akeeba\'s own site only): permanently delete a bundle. Its products are not deleted.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deleteBundle(
		#[Schema(description: 'The ID of the bundle to delete', minimum: 1)]
		int $id
	): bool
	{
		$this->autologMCPTool();

		return $this->paddleDelete('bundles/' . $id);
	}
}
