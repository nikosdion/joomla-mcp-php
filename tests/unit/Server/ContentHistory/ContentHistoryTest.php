<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Unit\Server\ContentHistory;

use Dionysopoulos\Mcp4Joomla\Server\ContentHistory\ContentHistory;
use Dionysopoulos\Mcp4Joomla\Tests\Unit\Stubs\TestContainerTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ContentHistoryTest extends TestCase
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

	private function refuses(callable $call): void
	{
		foreach (['get', 'post', 'patch', 'delete'] as $method)
		{
			$this->mockHttp->expects($this->never())->method($method);
		}

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('resource');
		$call();
	}

	public static function badResources(): array
	{
		$cases = [];

		foreach (['users/5?x=', '../v1/users', 'content/articles/../../users', 'users', ''] as $resource)
		{
			foreach (['list', 'keep', 'delete'] as $action)
			{
				$cases[$action . ' ' . $resource] = [$action, $resource];
			}
		}

		return $cases;
	}

	#[DataProvider('badResources')]
	public function testOnlyAcceptsResourcesWithHistory(string $action, string $resource): void
	{
		$history = new ContentHistory();

		$this->refuses(static fn() => match ($action)
		{
			'list'   => $history->listHistory($resource, 1),
			'keep'   => $history->keepHistory($resource, 1, 2),
			'delete' => $history->deleteHistory($resource, 1, 2),
		});
	}
}
