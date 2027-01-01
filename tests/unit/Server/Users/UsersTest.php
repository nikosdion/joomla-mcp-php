<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Unit\Server\Users;

use Dionysopoulos\Mcp4Joomla\Server\Users\Users;
use Dionysopoulos\Mcp4Joomla\Tests\Unit\Stubs\TestContainerTrait;
use PHPUnit\Framework\TestCase;

class UsersTest extends TestCase
{
	use TestContainerTrait;

	protected function setUp(): void
	{
		$this->setUpTestContainer();
	}

	protected function tearDown(): void
	{
		$this->tearDownTestContainer();
	}

	/**
	 * Creates a user, and returns the groups we asked Joomla for.
	 */
	private function groupsOfNewUser(int $status, array $options, ?array $groups = null): array
	{
		$items = array_map(static fn(array $option): array => ['type' => 'component', 'id' => '25', 'attributes' => $option], $options);
		$body  = $status === 200 ? ['data' => $items] : ['errors' => [['title' => 'No', 'code' => $status]]];
		$sent  = [];

		$this->mockHttp->expects($groups === null ? $this->once() : $this->never())->method('get')
			->with($this->stringContains('v1/config/com_users'))
			->willReturn(createJoomlaResponse($status, json_encode($body)));
		$this->mockHttp->expects($this->once())->method('post')->willReturnCallback(
			function (string $url, string $data) use (&$sent) {
				$sent = json_decode($data, true)['groups'];

				return createJoomlaResponse(200, '{"data":{"type":"users","id":"9","attributes":{}}}');
			}
		);

		(new Users())->createUser('Name', 'name', 'name@example.test', 'secret', groups: $groups);

		return $sent;
	}

	public function testUsesTheDefaultGroupOfTheSite(): void
	{
		$this->assertSame([5], $this->groupsOfNewUser(200, [['allowUserRegistration' => 0], ['new_usertype' => '5']]));
	}

	public function testFallsBackToRegisteredWhenItMayNotReadTheOptions(): void
	{
		$this->assertSame([2], $this->groupsOfNewUser(403, []));
	}

	public function testFallsBackToRegisteredWhenTheOptionIsNotSet(): void
	{
		$this->assertSame([2], $this->groupsOfNewUser(200, [['allowUserRegistration' => 0]]));
	}

	public function testDoesNotLookWhenItIsGivenGroups(): void
	{
		$this->assertSame([3, 4], $this->groupsOfNewUser(200, [], [3, 4]));
	}
}
