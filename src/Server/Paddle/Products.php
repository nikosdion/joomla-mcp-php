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
 * Products of Paddle Integration (com_paddle), which only exists on Akeeba's own site.
 */
class Products
{
	use PaddleRequestTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;
	use TitleToAliasTrait;

	#[McpTool(
		name: 'paddle_products_list',
		description: 'Paddle Integration (Akeeba\'s own site only): list the products for sale. What a product does not have of its own is null; the site uses what is in "defaults" instead. The default price is only used when Paddle does not have a price either.',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listProducts(
		#[Schema(description: 'Search the title and description. Start it with "id:" for a product ID, or "paddle:" for the ID of the product at Paddle.')]
		?string $filterSearch = null,
		#[Schema(description: 'Filter by viewing access level ID')]
		?int $filterAccess = null,
		#[Schema(description: 'Filter by state: 1 = enabled, 0 = disabled', enum: [null, 0, 1])]
		?int $filterEnabled = null,
		#[Schema(description: 'Field to order results by', enum: [null, 'title', 'paddle_product_id', 'access', 'ordering'])]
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

		return $this->withoutSecret($this->paddleList(
			'products',
			[
				'search'  => $filterSearch,
				'access'  => $filterAccess,
				'enabled' => $filterEnabled,
			],
			$orderBy, $orderDirection, $pageLimit, $pageOffset
		));
	}

	#[McpTool(
		name: 'paddle_products_read',
		description: 'Paddle Integration (Akeeba\'s own site only): read a product. What a product does not have of its own is null; the site uses what is in "defaults" instead. The default price is only used when Paddle does not have a price either.',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readProduct(
		#[Schema(description: 'The ID of the product to read', minimum: 1)]
		int $id
	)
	{
		$this->autologMCPTool();

		return $this->withoutSecret($this->paddleGet('products/' . $id, 'products'));
	}

	#[McpTool(
		name: 'paddle_products_create',
		description: 'Paddle Integration (Akeeba\'s own site only): create a product. What is left out of the price, periods and discounts is taken from the defaults of the site.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function createProduct(
		#[Schema(description: 'The title of the product', minLength: 1)]
		string $title,
		#[Schema(description: 'The alias of the product, used in URLs. The default is made from the title.')]
		?string $slug = null,
		#[Schema(description: 'The path or URL of the product\'s image')]
		string $image = '',
		#[Schema(description: 'The description, as HTML')]
		?string $description = null,
		#[Schema(description: 'The URL of the page about the product')]
		?string $productUrl = null,
		#[Schema(description: 'The ID of this product at Paddle')]
		?string $paddleProductId = null,
		#[Schema(description: 'The IDs of the user groups which an active subscription to this product gives. Replaces the current ones.', items: ['type' => 'integer'])]
		?array $usergroups = null,
		#[Schema(description: 'The ID of the viewing access level', minimum: 1)]
		int $access = 1,
		#[Schema(description: '1 = enabled, 0 = disabled', enum: [0, 1])]
		int $enabled = 1,
		#[Schema(description: 'The position of the product in lists')]
		?int $ordering = null,
		#[Schema(description: 'The price, without tax, in the currency of the site', minimum: 0, maximum: 9999.99)]
		?float $price = null,
		#[Schema(description: 'How long a subscription lasts, as an ISO 8601 duration, e.g. P1Y for a year or P6M for six months', pattern: '^P([0-9]+[YMWD])+$')]
		?string $period = null,
		#[Schema(description: 'How long before the end of a subscription it can be renewed, as an ISO 8601 duration, e.g. P3M', pattern: '^P([0-9]+[YMWD])+$')]
		?string $renewalPeriod = null,
		#[Schema(description: 'How long after the end of a subscription its renewal still gets a discount, as an ISO 8601 duration, e.g. P1M', pattern: '^P([0-9]+[YMWD])+$')]
		?string $renewalGrace = null,
		#[Schema(description: 'The discount, in percent, for adding this product to other subscriptions through a bundle', minimum: 0, maximum: 100)]
		?float $addonDiscount = null,
		#[Schema(description: 'The discount, in percent, for adding this product to other subscriptions without a bundle', minimum: 0, maximum: 100)]
		?float $addonNonBundleDiscount = null,
		#[Schema(description: 'The discount, in percent, for renewing only this product', minimum: 0, maximum: 100)]
		?float $renewalDiscount = null,
		#[Schema(description: 'The discount, in percent, for renewing several products together', minimum: 0, maximum: 100)]
		?float $multiRenewalDiscount = null,
		#[Schema(description: 'The discount, in percent, for a late renewal', minimum: 0, maximum: 100)]
		?float $lateRenewalDiscount = null,
		#[Schema(description: 'When every subscription to this product ends, instead of after a period, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00')]
		?string $fixedExpiration = null
	)
	{
		$this->autologMCPTool();

		return $this->withoutSecret($this->paddleSend('post', 'products', 'products', [
			'title'             => $title,
			'slug'              => $slug ?? $this->titleToAlias($title),
			'image'             => $image,
			'description'       => $description,
			'product_url'       => $productUrl,
			'paddle_product_id' => $paddleProductId,
			'usergroups'        => $usergroups,
			'access'            => $access,
			'enabled'           => $enabled,
			'ordering'          => $ordering,
			'price'             => $price,
			'period'            => $period,
			'renewal_period'    => $renewalPeriod,
			'renewgrace'        => $renewalGrace,
			'addon'             => $addonDiscount,
			'addon_nonbundle'   => $addonNonBundleDiscount,
			'renewal'           => $renewalDiscount,
			'multirenewal'      => $multiRenewalDiscount,
			'late_renewal'      => $lateRenewalDiscount,
			'fixed_expiration'  => $fixedExpiration,
		]));
	}

	#[McpTool(
		name: 'paddle_products_update',
		description: 'Paddle Integration (Akeeba\'s own site only): change a product. What is left out stays as it is.',
		annotations: new ToolAnnotations(idempotentHint: true)
	)]
	public function updateProduct(
		#[Schema(description: 'The ID of the product to change', minimum: 1)]
		int $id,
		#[Schema(description: 'The new title', minLength: 1)]
		?string $title = null,
		#[Schema(description: 'The new alias, used in URLs', minLength: 1)]
		?string $slug = null,
		#[Schema(description: 'The new path or URL of the product\'s image')]
		?string $image = null,
		#[Schema(description: 'The description, as HTML')]
		?string $description = null,
		#[Schema(description: 'The URL of the page about the product')]
		?string $productUrl = null,
		#[Schema(description: 'The ID of this product at Paddle')]
		?string $paddleProductId = null,
		#[Schema(description: 'The IDs of the user groups which an active subscription to this product gives. Replaces the current ones.', items: ['type' => 'integer'])]
		?array $usergroups = null,
		#[Schema(description: 'The ID of the viewing access level', minimum: 1)]
		?int $access = null,
		#[Schema(description: '1 = enabled, 0 = disabled', enum: [null, 0, 1])]
		?int $enabled = null,
		#[Schema(description: 'The position of the product in lists')]
		?int $ordering = null,
		#[Schema(description: 'The price, without tax, in the currency of the site', minimum: 0, maximum: 9999.99)]
		?float $price = null,
		#[Schema(description: 'How long a subscription lasts, as an ISO 8601 duration, e.g. P1Y for a year or P6M for six months', pattern: '^P([0-9]+[YMWD])+$')]
		?string $period = null,
		#[Schema(description: 'How long before the end of a subscription it can be renewed, as an ISO 8601 duration, e.g. P3M', pattern: '^P([0-9]+[YMWD])+$')]
		?string $renewalPeriod = null,
		#[Schema(description: 'How long after the end of a subscription its renewal still gets a discount, as an ISO 8601 duration, e.g. P1M', pattern: '^P([0-9]+[YMWD])+$')]
		?string $renewalGrace = null,
		#[Schema(description: 'The discount, in percent, for adding this product to other subscriptions through a bundle', minimum: 0, maximum: 100)]
		?float $addonDiscount = null,
		#[Schema(description: 'The discount, in percent, for adding this product to other subscriptions without a bundle', minimum: 0, maximum: 100)]
		?float $addonNonBundleDiscount = null,
		#[Schema(description: 'The discount, in percent, for renewing only this product', minimum: 0, maximum: 100)]
		?float $renewalDiscount = null,
		#[Schema(description: 'The discount, in percent, for renewing several products together', minimum: 0, maximum: 100)]
		?float $multiRenewalDiscount = null,
		#[Schema(description: 'The discount, in percent, for a late renewal', minimum: 0, maximum: 100)]
		?float $lateRenewalDiscount = null,
		#[Schema(description: 'When every subscription to this product ends, instead of after a period, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00. An empty string removes it.')]
		?string $fixedExpiration = null,
		#[Schema(description: 'What the product must no longer have of its own, so that the default of the site is used. Discounts: addon, addon_nonbundle, renewal, multirenewal, late_renewal.', items: ['type' => 'string', 'enum' => ['price', 'period', 'renewal_period', 'renewgrace', 'addon', 'addon_nonbundle', 'renewal', 'multirenewal', 'late_renewal']])]
		?array $useDefaultFor = null
	)
	{
		$this->autologMCPTool();

		return $this->withoutSecret($this->paddleSend('patch', 'products/' . $id, 'products', array_replace([
			'title'             => $title,
			'slug'              => $slug,
			'image'             => $image,
			'description'       => $description,
			'product_url'       => $productUrl,
			'paddle_product_id' => $paddleProductId,
			'usergroups'        => $usergroups,
			'access'            => $access,
			'enabled'           => $enabled,
			'ordering'          => $ordering,
			'price'             => $price,
			'period'            => $period,
			'renewal_period'    => $renewalPeriod,
			'renewgrace'        => $renewalGrace,
			'addon'             => $addonDiscount,
			'addon_nonbundle'   => $addonNonBundleDiscount,
			'renewal'           => $renewalDiscount,
			'multirenewal'      => $multiRenewalDiscount,
			'late_renewal'      => $lateRenewalDiscount,
			'fixed_expiration'  => $fixedExpiration,
		], array_fill_keys($useDefaultFor ?? [], ''))));
	}

	#[McpTool(
		name: 'paddle_products_delete',
		description: 'Paddle Integration (Akeeba\'s own site only): permanently delete a product. Fails when there are subscriptions to it.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deleteProduct(
		#[Schema(description: 'The ID of the product to delete', minimum: 1)]
		int $id
	): bool
	{
		$this->autologMCPTool();

		return $this->paddleDelete('products/' . $id);
	}

	/**
	 * Removes the Paddle secret of products from a reply, so that it never ends up in a conversation.
	 */
	private function withoutSecret(object $reply): object
	{
		foreach (is_array($reply->data) ? $reply->data : [$reply->data] as $product)
		{
			unset($product->attributes->paddle_secret);
		}

		return $reply;
	}
}
