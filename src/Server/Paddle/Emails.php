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
 * Records of the emails which Paddle Integration (com_paddle) sent. It only exists on Akeeba's own site.
 */
class Emails
{
	use PaddleRequestTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;

	#[McpTool(
		name: 'paddle_emails_list',
		description: 'Paddle Integration (Akeeba\'s own site only): list the emails sent to customers about their subscriptions',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listEmails(
		#[Schema(description: 'Search the subject, the text, the email address and the username. Start it with a prefix to search one thing: "id:" for an email ID, "subscription:" for a subscription ID, "product:" for a product title, "product_id:" for a product ID, "subject:", "body:", "user_id:" for a user ID, "username:", "email:" or "name:" for the customer. Only one prefix can be used at a time.')]
		?string $filterSearch = null,
		#[Schema(description: 'Filter by the kind of email, e.g. com_paddle.renew')]
		?string $filterKey = null,
		#[Schema(description: 'Filter by subscription ID')]
		?int $filterSubscription = null,
		#[Schema(description: 'Only emails sent at or after this time, in the time zone of the user whose API token this is, e.g. 2026-01-31T13:00')]
		?string $filterCreatedAfter = null,
		#[Schema(description: 'Only emails sent at or before this time, in the time zone of the user whose API token this is, e.g. 2026-01-31T13:00')]
		?string $filterCreatedBefore = null,
		#[Schema(description: 'Field to order results by', enum: [null, 'id', 'subscription_id', 'key', 'created', 'product_title', 'username'])]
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
			'emails',
			[
				'search'          => $filterSearch,
				'key'             => $filterKey,
				'subscription_id' => $filterSubscription,
				'created_after'   => $filterCreatedAfter,
				'created_before'  => $filterCreatedBefore,
			],
			$orderBy, $orderDirection, $pageLimit, $pageOffset
		);
	}

	#[McpTool(
		name: 'paddle_emails_read',
		description: 'Paddle Integration (Akeeba\'s own site only): read an email sent to a customer, with its text',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readEmail(
		#[Schema(description: 'The ID of the email to read', minimum: 1)]
		int $id
	)
	{
		$this->autologMCPTool();

		return $this->paddleGet('emails/' . $id, 'emails');
	}

	#[McpTool(
		name: 'paddle_emails_delete',
		description: 'Paddle Integration (Akeeba\'s own site only): permanently delete the record of an email which was sent',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deleteEmail(
		#[Schema(description: 'The ID of the email to delete', minimum: 1)]
		int $id
	): bool
	{
		$this->autologMCPTool();

		return $this->paddleDelete('emails/' . $id);
	}
}
