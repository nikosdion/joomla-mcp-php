<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Unit\Server\Fields;

use Dionysopoulos\Mcp4Joomla\Server\Fields\FieldGroups;
use Dionysopoulos\Mcp4Joomla\Server\Fields\Fields;
use Dionysopoulos\Mcp4Joomla\Tests\Unit\Stubs\TestContainerTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The context is a part of the address. Those of field groups start with "groups", so that must not be a context of fields.
 */
class ContextTest extends TestCase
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

	public static function badContexts(): array
	{
		$cases = [];

		foreach (['groups/users', 'groups', 'GROUPS/users', 'groups%2Fusers', 'users/', '/users', "users\n", ''] as $context)
		{
			foreach ([Fields::class => ['listFields', 'readField', 'createField', 'updateField', 'deleteField'], FieldGroups::class => ['listFieldGroups', 'readFieldGroup', 'createFieldGroup', 'updateFieldGroup', 'deleteFieldGroup']] as $class => $methods)
			{
				foreach ($methods as $method)
				{
					$cases[$method . ' ' . json_encode($context)] = [$class, $method, $context];
				}
			}
		}

		return $cases;
	}

	#[DataProvider('badContexts')]
	public function testRefusesOtherAddresses(string $class, string $method, string $context): void
	{
		$arguments = match (true)
		{
			str_starts_with($method, 'list')   => [$context],
			$method === 'createField'          => [$context, 'Title', 'text'],
			str_starts_with($method, 'create') => [$context, 'Title'],
			default                            => [$context, 7],
		};

		$this->refuses(static fn() => (new $class())->$method(...$arguments), 'context');
	}

	/**
	 * Other extensions have contexts too, such as ats/tickets.
	 */
	public function testAcceptsContextsOfOtherExtensions(): void
	{
		$this->mockHttp->expects($this->once())->method('get')->with($this->stringEndsWith('/v1/fields/ats/tickets'))
			->willReturn(createJoomlaResponse(200, '{"data":[]}'));

		$this->assertSame([], (new Fields())->listFields('ats/tickets')->data);
	}
}
