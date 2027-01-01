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
 * Customers' user accounts, through Paddle Integration (com_paddle), which only exists on Akeeba's own site.
 */
class Users
{
	use PaddleRequestTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;

	#[McpTool(
		name: 'paddle_users_list',
		description: 'Paddle Integration (Akeeba\'s own site only): list user accounts with their country, activation, multi-factor authentication and number of notes. The other user tools do not have these.',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listUsers(
		#[Schema(description: 'Search the name, username and email address. Start it with "id:" for a user ID, or "username:" for the username only.')]
		?string $filterSearch = null,
		#[Schema(description: 'Filter by blocked accounts: 1 = blocked, 0 = not blocked', enum: [null, 0, 1])]
		?int $filterBlocked = null,
		#[Schema(description: 'Filter by activated accounts: 1 = activated, 0 = not activated', enum: [null, 0, 1])]
		?int $filterActivated = null,
		#[Schema(description: 'Filter by multi-factor authentication: 1 = set up, 0 = not set up', enum: [null, 0, 1])]
		?int $filterMfa = null,
		#[Schema(description: 'Filter by user group ID')]
		?int $filterGroup = null,
		#[Schema(description: 'Only users registered at or after this time, in UTC, as YYYY-MM-DD HH:MM:SS')]
		?string $filterRegisteredAfter = null,
		#[Schema(description: 'Only users registered at or before this time, in UTC, as YYYY-MM-DD HH:MM:SS')]
		?string $filterRegisteredBefore = null,
		#[Schema(description: 'Only users who last logged in at or after this time, in UTC, as YYYY-MM-DD HH:MM:SS')]
		?string $filterLastVisitAfter = null,
		#[Schema(description: 'Only users who last logged in at or before this time, in UTC, as YYYY-MM-DD HH:MM:SS')]
		?string $filterLastVisitBefore = null,
		#[Schema(description: 'Field to order results by', enum: [null, 'name', 'username', 'email', 'block', 'activation', 'registerDate', 'lastvisitDate', 'id'])]
		?string $orderBy = null,
		#[Schema(description: 'Sort direction', enum: [null, 'ASC', 'DESC'])]
		?string $orderDirection = null,
		#[Schema(description: 'Maximum number of items to return per page. The default is 20.', minimum: 1, maximum: 100)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		// com_paddle takes 0 for the accounts which are activated.
		return $this->paddleList(
			'users',
			[
				'search'            => $filterSearch,
				'state'             => $filterBlocked,
				'active'            => $filterActivated === null ? null : 1 - $filterActivated,
				'mfa'               => $filterMfa,
				'group_id'          => $filterGroup,
				'registered_after'  => $filterRegisteredAfter,
				'registered_before' => $filterRegisteredBefore,
				'lastvisit_after'   => $filterLastVisitAfter,
				'lastvisit_before'  => $filterLastVisitBefore,
			],
			$orderBy, $orderDirection, $pageLimit, $pageOffset
		);
	}

	#[McpTool(
		name: 'paddle_users_read',
		description: 'Paddle Integration (Akeeba\'s own site only): read a user account',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readUser(
		#[Schema(description: 'The ID of the user to read', minimum: 1)]
		int $id
	)
	{
		$this->autologMCPTool();

		return $this->paddleGet('users/' . $id, 'users');
	}

	#[McpTool(
		name: 'paddle_users_update',
		description: 'Paddle Integration (Akeeba\'s own site only): change the user account of a customer. What is left out stays as it is. Refused for accounts which can log into the administrator (staff_account).',
		annotations: new ToolAnnotations(destructiveHint: true, idempotentHint: true)
	)]
	public function updateUser(
		#[Schema(description: 'The ID of the user to change', minimum: 1)]
		int $id,
		#[Schema(description: 'The full name', minLength: 1)]
		?string $name = null,
		#[Schema(description: 'The username', minLength: 2, maxLength: 150)]
		?string $username = null,
		#[Schema(description: 'The email address', format: 'email', maxLength: 100)]
		?string $email = null,
		#[Schema(description: 'The new password', minLength: 1)]
		?string $password = null,
		#[Schema(description: 'The IDs of the user groups. Replaces the current ones. Groups which can log into the administrator are refused.', items: ['type' => 'integer'], minItems: 1)]
		?array $groups = null,
		#[Schema(description: '1 = blocked, 0 = not blocked', enum: [null, 0, 1])]
		?int $block = null,
		#[Schema(description: 'Receive system emails: 1 = yes, 0 = no', enum: [null, 0, 1])]
		?int $sendEmail = null,
		#[Schema(description: 'The two letter country code. An empty string removes it.')]
		?string $country = null
	)
	{
		$this->autologMCPTool();

		return $this->paddleSend('patch', 'users/' . $id, 'users', [
			'name'      => $name,
			'username'  => $username,
			'email'     => $email,
			'password'  => $password,
			'groups'    => $groups,
			'block'     => $block,
			'sendEmail' => $sendEmail,
			'country'   => $country,
		]);
	}

	#[McpTool(
		name: 'paddle_users_activate',
		description: 'Paddle Integration (Akeeba\'s own site only): activate the user account of a customer who registered but did not confirm their email address. Unblocks the account and emails them. Refused for accounts which can log into the administrator (staff_account).',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function activateUser(
		#[Schema(description: 'The ID of the user to activate', minimum: 1)]
		int $id
	)
	{
		$this->autologMCPTool();

		return $this->paddleSend('post', 'users/' . $id . '/activate', 'users');
	}

	#[McpTool(
		name: 'paddle_users_passwordreset',
		description: 'Paddle Integration (Akeeba\'s own site only): make a password reset link for a customer, without sending it. WARNING: whoever has the link in the reply can take over the account. Only use this when the user asked for it. Refused for accounts which can log into the administrator (staff_account).',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function resetPassword(
		#[Schema(description: 'The ID of the user whose password to reset', minimum: 1)]
		int $id
	)
	{
		$this->autologMCPTool();

		return $this->paddleSend('post', 'users/' . $id . '/passwordreset', 'passwordresets');
	}

	#[McpTool(
		name: 'paddle_users_mfareset',
		description: 'Paddle Integration (Akeeba\'s own site only): remove all multi-factor authentication methods of a customer, for when they are locked out of their account. Refused for accounts which can log into the administrator (staff_account).',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function resetMfa(
		#[Schema(description: 'The ID of the user whose multi-factor authentication to remove', minimum: 1)]
		int $id
	)
	{
		$this->autologMCPTool();

		return $this->paddleSend('post', 'users/' . $id . '/mfareset', 'users');
	}
}
