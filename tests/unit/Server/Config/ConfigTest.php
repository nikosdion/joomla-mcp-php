<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Unit\Server\Config;

use Dionysopoulos\Mcp4Joomla\Server\Config\Config;
use Dionysopoulos\Mcp4Joomla\Tests\Unit\Stubs\TestContainerTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The tools for components must not reach the configuration of the site, which has tools of its own.
 */
class ConfigTest extends TestCase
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

	private function refuses(callable $call, string $message): void
	{
		foreach (['get', 'post', 'patch', 'delete'] as $method)
		{
			$this->mockHttp->expects($this->never())->method($method);
		}

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage($message);
		$call();
	}

	public static function badNames(): array
	{
		return [['application'], ['Application'], ['com_users/x'], ["com_users\n"], ['com_%61'], ['']];
	}

	#[DataProvider('badNames')]
	public function testReadOnlyAcceptsComponents(string $name): void
	{
		$this->refuses(static fn() => (new Config())->readComponentConfig($name), 'component');
	}

	#[DataProvider('badNames')]
	public function testUpdateOnlyAcceptsComponents(string $name): void
	{
		$this->refuses(static fn() => (new Config())->updateComponentConfig($name, ['a' => 1]), 'component');
	}

	public function testReadsComponent(): void
	{
		$this->mockHttp->expects($this->once())->method('get')->with($this->stringEndsWith('/v1/config/com_users'))
			->willReturn(createJoomlaResponse(200, '{"data":[]}'));

		$this->assertSame([], (new Config())->readComponentConfig('com_users')->data);
	}
}
