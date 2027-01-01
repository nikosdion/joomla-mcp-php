<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

/**
 * Sending private messages.
 *
 * Joomla answers "Resource not found" to every message it has saved, which is also what it answers when it has no
 * messages API.
 */
final class MessagesTest extends IntegrationTestCase
{
	private function message(int $recipient): array
	{
		return ['userIdTo' => $recipient, 'subject' => 'Subject ' . self::$unique, 'message' => 'Text ' . self::$unique];
	}

	public function testSendsAMessage(): void
	{
		$message = $this->message(self::$site->adminId);

		$this->assertTrue(self::call('messages_create', $message));

		$found = array_values(array_filter(
			self::call('messages_list', ['pageLimit' => 1000])->data,
			static fn(object $item): bool => $item->attributes->subject === $message['subject']
		));
		$this->assertCount(1, $found);
		$this->afterwards('messages_delete', ['id' => (int) $found[0]->id]);
		$this->assertSame($message['message'], $found[0]->attributes->message);
	}

	/**
	 * Joomla's API saves every change to a message, and to its state, as a new message.
	 */
	public function testDoesNotOfferToChangeMessages(): void
	{
		$this->assertEqualsCanonicalizing(
			['messages_list', 'messages_read', 'messages_create', 'messages_delete'],
			array_values(preg_grep('/^messages_/', array_keys(self::$mcp->listTools())))
		);
	}

	public function testDeletesOnlyTheMessage(): void
	{
		self::call('messages_create', $this->message(self::$site->adminId));
		$before = self::listIds('messages_list');
		$id     = max(array_map('intval', $before));

		$this->assertTrue(self::call('messages_delete', ['id' => $id]));
		$this->assertEqualsCanonicalizing(array_values(array_diff($before, [(string) $id])), self::listIds('messages_list'));
	}

	public function testSendsAMessageToSomeoneElse(): void
	{
		// We cannot see the messages of others.
		$recipient = (int) self::call('users_create', [
			'name'     => 'Recipient', 'username' => 'recipient-' . self::$unique, 'groups' => [8],
			'email'    => 'recipient-' . self::$unique . '@example.test',
			'password' => 'End2End-Test-Passw0rd',
		])->data->id;
		$this->afterwards('users_delete', ['id' => $recipient]);

		$this->assertTrue(self::call('messages_create', $this->message($recipient)));
	}

	public function testReportsWhatJoomlaRefuses(): void
	{
		$send = fn(int $recipient): string => self::callExpectingError('messages_create', $this->message($recipient));

		$this->assertStringContainsString('Invalid recipient', $send(99999999));
		$this->assertStringContainsString('not authorised', $send(self::$site->customerId));
		// Their inbox is locked.
		$this->assertStringContainsString('Save failed', $send(self::$site->lockedId));
	}

	public function testReportsThatThereIsNoMessagesApi(): void
	{
		$plugins = array_values(array_filter(
			self::call('plugins_list', ['pageLimit' => 1000])->data,
			static fn(object $plugin): bool => $plugin->attributes->folder === 'webservices'
				&& $plugin->attributes->element === 'messages'
		));
		$id      = (int) $plugins[0]->id;

		$this->afterwards('plugins_update', ['id' => $id, 'enabled' => 1]);
		self::call('plugins_update', ['id' => $id, 'enabled' => 0]);

		$this->assertStringContainsString(
			'not found',
			self::callExpectingError('messages_create', $this->message(self::$site->adminId))
		);
	}
}
