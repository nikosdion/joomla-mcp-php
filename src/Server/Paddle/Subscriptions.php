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
use Dionysopoulos\Mcp4Joomla\Utility\VarToLogTrait;
use PhpMcp\Schema\ToolAnnotations;
use PhpMcp\Server\Attributes\McpTool;
use PhpMcp\Server\Attributes\Schema;

/**
 * Subscriptions of Paddle Integration (com_paddle), which only exists on Akeeba's own site.
 */
class Subscriptions
{
	use PaddleRequestTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;

	#[McpTool(
		name: 'paddle_subscriptions_list',
		description: 'Paddle Integration (Akeeba\'s own site only): list the subscriptions of customers to products',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listSubscriptions(
		#[Schema(description: 'Search the product title, the notes, and the name, username and email address of the customer. Start it with a prefix to search one thing: "id:" for a subscription ID, "user_id:" for a user ID, "username:", "email:" or "name:" for the customer, "note:" for the notes. Only one prefix can be used at a time.')]
		?string $filterSearch = null,
		#[Schema(description: 'Filter by product ID')]
		?int $filterProduct = null,
		#[Schema(description: 'Filter by the customer\'s user ID')]
		?int $filterUser = null,
		#[Schema(description: 'Filter by state: N = new, not paid yet; A = active; S = suspended; E = expired', enum: [null, 'N', 'A', 'S', 'E'])]
		?string $filterState = null,
		#[Schema(description: 'Only subscriptions which started at or after this time, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00')]
		?string $filterCreatedAfter = null,
		#[Schema(description: 'Only subscriptions which end at or before this time, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00')]
		?string $filterSuspendsBefore = null,
		#[Schema(description: 'Field to order results by', enum: [null, 'id', 'title', 'username', 'user_id', 'product_id', 'state', 'created_on', 'suspends_on'])]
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
			'subscriptions',
			[
				'search'     => $filterSearch,
				'product_id' => $filterProduct,
				'user_id'    => $filterUser,
				'state'      => $filterState,
				'since'      => $filterCreatedAfter,
				'until'      => $filterSuspendsBefore,
			],
			$orderBy, $orderDirection, $pageLimit, $pageOffset
		);
	}

	#[McpTool(
		name: 'paddle_subscriptions_read',
		description: 'Paddle Integration (Akeeba\'s own site only): read a subscription of a customer',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readSubscription(
		#[Schema(description: 'The ID of the subscription to read', minimum: 1)]
		int $id
	)
	{
		$this->autologMCPTool();

		return $this->paddleGet('subscriptions/' . $id, 'subscriptions');
	}

	#[McpTool(
		name: 'paddle_subscriptions_create',
		description: 'Paddle Integration (Akeeba\'s own site only): create a subscription, without a payment. This also changes the user groups of the customer, which decide what they can download and where they get support.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function createSubscription(
		#[Schema(description: 'The ID of the customer\'s user account', minimum: 1)]
		int $userId,
		#[Schema(description: 'The ID of the product', minimum: 1)]
		int $productId,
		#[Schema(description: 'The state: N = new, not paid yet; A = active; S = suspended; E = expired', enum: ['N', 'A', 'S', 'E'])]
		string $state = 'N',
		#[Schema(description: 'When it started, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00. The default is now.')]
		?string $createdOn = null,
		#[Schema(description: 'When it ends, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00. The default depends on the product.')]
		?string $suspendsOn = null,
		#[Schema(description: 'Notes of the staff about the subscription, as HTML')]
		?string $notes = null
	)
	{
		$this->autologMCPTool();

		return $this->paddleSend('post', 'subscriptions', 'subscriptions', [
			'user_id'     => $userId,
			'product_id'  => $productId,
			'state'       => $state,
			'created_on'  => $createdOn,
			'suspends_on' => $suspendsOn,
			'notes'       => $notes,
		]);
	}

	#[McpTool(
		name: 'paddle_subscriptions_update',
		description: 'Paddle Integration (Akeeba\'s own site only): change a subscription. What is left out stays as it is. This also changes the user groups of the customer, which decide what they can download and where they get support.',
		annotations: new ToolAnnotations(destructiveHint: true, idempotentHint: true)
	)]
	public function updateSubscription(
		#[Schema(description: 'The ID of the subscription to change', minimum: 1)]
		int $id,
		#[Schema(description: 'The ID of the user account to move the subscription to', minimum: 1)]
		?int $userId = null,
		#[Schema(description: 'The ID of the product', minimum: 1)]
		?int $productId = null,
		#[Schema(description: 'The new state: N = new, not paid yet; A = active; S = suspended; E = expired', enum: [null, 'N', 'A', 'S', 'E'])]
		?string $state = null,
		#[Schema(description: 'When it started, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00')]
		?string $createdOn = null,
		#[Schema(description: 'When it ends, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00')]
		?string $suspendsOn = null,
		#[Schema(description: 'Notes of the staff about the subscription, as HTML')]
		?string $notes = null
	)
	{
		$this->autologMCPTool();

		return $this->paddleSend('patch', 'subscriptions/' . $id, 'subscriptions', [
			'user_id'     => $userId,
			'product_id'  => $productId,
			'state'       => $state,
			'created_on'  => $createdOn,
			'suspends_on' => $suspendsOn,
			'notes'       => $notes,
		]);
	}

	#[McpTool(
		name: 'paddle_subscriptions_delete',
		description: 'Paddle Integration (Akeeba\'s own site only): permanently delete a subscription. Fails when it has payments. The customer keeps the user groups they got from it; to take these away, change its state to E before you delete it.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deleteSubscription(
		#[Schema(description: 'The ID of the subscription to delete', minimum: 1)]
		int $id
	): bool
	{
		$this->autologMCPTool();

		return $this->paddleDelete('subscriptions/' . $id);
	}
}
