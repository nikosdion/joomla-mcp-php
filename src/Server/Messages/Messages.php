<?php
/**
 * @package       joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license       AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Server\Messages;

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
 * MCP elements for Joomla! private messages management
 *
 * @see  ../../../http/README.md for details
 */
class Messages
{
	use HandleJoomlaAPIErrorTrait;
	use GetDataFromResponseTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;

	#[McpTool(
		name: 'messages_list',
		description: 'List existing private messages',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listMessages(
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/messages');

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

		return $this->getDataFromResponse($response, 'messages');
	}

	#[McpTool(
		name: 'messages_read',
		description: 'Retrieve the information of the specified private message',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readMessage(
		#[Schema(description: 'The ID of the message to retrieve')]
		int $id
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/messages/' . $id);
		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'messages');
	}

	#[McpTool(
		name: 'messages_create',
		description: 'Send a private message to a user who can use the private messages of the Joomla administrator. Returns true when it is sent. Joomla does not tell the ID of the new message.'
	)]
	public function createMessage(
		#[Schema(description: 'The ID of the Joomla user to send the message to', minimum: 1)]
		int $userIdTo,
		#[Schema(description: 'Message subject', minLength: 1, maxLength: 255)]
		string $subject,
		#[Schema(description: 'Message body text', minLength: 1)]
		string $message
	): bool
	{
		$this->autologMCPTool();

		$postData = [
			'user_id_to' => $userIdTo,
			'subject'    => $subject,
			'message'    => $message,
		];

		$postData = array_filter($postData, fn($v) => $v !== null);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/messages');

		$response = $http->post($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		// Joomla loses the ID of the message it has just saved, looks for message 0, and answers 404. A message which it
		// does not save gets another status. The one other reason for a 404 is that the site has no messages API, and then
		// we cannot list the messages either.
		if ($response->getStatusCode() === 404)
		{
			$this->listMessages(pageLimit: 1);

			return true;
		}

		$this->handlePossibleJoomlaAPIError($response);

		return true;
	}

	#[McpTool(
		name: 'messages_delete',
		description: 'Permanently deletes a private message you have received. The Joomla API cannot move a message to the trash, mark it as read, or change it.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deleteMessage(
		#[Schema(description: 'The ID of the message to delete')]
		int $id
	): bool
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/messages/' . $id);
		$response = $http->delete($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $response->getStatusCode() === 204;
	}
}
