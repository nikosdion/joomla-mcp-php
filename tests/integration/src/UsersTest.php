<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

/**
 * The user group of new users.
 */
final class UsersTest extends IntegrationTestCase
{
	public function testUsesTheDefaultGroupOfTheSite(): void
	{
		foreach ([3, 2] as $i => $group)
		{
			self::patch('config/com_users', ['new_usertype' => (string) $group]);

			$name = "default-$i-" . self::$unique;
			$id   = (int) self::call('users_create', [
				'name' => 'User', 'username' => $name, 'email' => $name . '@example.test', 'password' => 'End2End-Test-Passw0rd',
			])->data->id;
			$this->afterwards('users_delete', ['id' => $id]);

			$this->assertSame(
				[$group], array_values(array_map('intval', (array) self::call('users_read', ['id' => $id])->data->attributes->groups))
			);
		}
	}
}
