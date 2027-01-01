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
 * Notes of the staff about users, through Paddle Integration (com_paddle), which only exists on Akeeba's own site.
 */
class UserNotes
{
	use PaddleRequestTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;

	#[McpTool(
		name: 'paddle_usernotes_list',
		description: 'Paddle Integration (Akeeba\'s own site only): list the notes of the staff about a user, newest first',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listNotes(
		#[Schema(description: 'The ID of the user', minimum: 1)]
		int $userId
	)
	{
		$this->autologMCPTool();

		return $this->paddleGet('users/' . $userId . '/notes', 'usernotes');
	}

	#[McpTool(
		name: 'paddle_usernotes_create',
		description: 'Paddle Integration (Akeeba\'s own site only): add a note about a user. The user does not see it.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function createNote(
		#[Schema(description: 'The ID of the user', minimum: 1)]
		int $userId,
		#[Schema(description: 'The subject', minLength: 1, maxLength: 100)]
		string $subject,
		#[Schema(description: 'The text, as HTML', minLength: 1)]
		string $body
	)
	{
		$this->autologMCPTool();

		return $this->paddleSend('post', 'users/' . $userId . '/notes', 'usernotes', [
			'subject' => $subject,
			'body'    => $body,
		]);
	}

	#[McpTool(
		name: 'paddle_usernotes_update',
		description: 'Paddle Integration (Akeeba\'s own site only): change a note about a user. What is left out stays as it is.',
		annotations: new ToolAnnotations(idempotentHint: true)
	)]
	public function updateNote(
		#[Schema(description: 'The ID of the note to change', minimum: 1)]
		int $id,
		#[Schema(description: 'The new subject', minLength: 1, maxLength: 100)]
		?string $subject = null,
		#[Schema(description: 'The new text, as HTML', minLength: 1)]
		?string $body = null
	)
	{
		$this->autologMCPTool();

		return $this->paddleSend('patch', 'usernotes/' . $id, 'usernotes', [
			'subject' => $subject,
			'body'    => $body,
		]);
	}

	#[McpTool(
		name: 'paddle_usernotes_delete',
		description: 'Paddle Integration (Akeeba\'s own site only): permanently delete a note about a user',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deleteNote(
		#[Schema(description: 'The ID of the note to delete', minimum: 1)]
		int $id
	): bool
	{
		$this->autologMCPTool();

		return $this->paddleDelete('usernotes/' . $id);
	}
}
