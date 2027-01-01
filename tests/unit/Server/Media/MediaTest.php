<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Unit\Server\Media;

use Dionysopoulos\Mcp4Joomla\Server\Media\Media;
use Dionysopoulos\Mcp4Joomla\Tests\Unit\Stubs\TestContainerTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * cURL resolves the ".." in an address. A path with it could reach a part of the API which was not offered.
 */
class MediaTest extends TestCase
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
		$this->expectExceptionMessage('path');
		$call();
	}

	public static function badPaths(): array
	{
		$cases = [];

		foreach ([
			'../../users/5', 'local-images:/../../../users/5', '%2e%2e/%2E%2E/users/5', '..%2f..%2fusers/5', 'a/./b.png', '..\\..\\users\\5', 'a/..',
			"a\0.png", "a\n.png",
		] as $path)
		{
			foreach (['read', 'create', 'update', 'delete', 'list'] as $action)
			{
				// Only the part which goes into the address is ever decoded.
				if (!str_contains($path, '%') || in_array($action, ['read', 'update', 'delete'], true))
				{
					$cases[$action . ' ' . json_encode($path)] = [$action, $path];
				}
			}
		}

		return $cases;
	}

	#[DataProvider('badPaths')]
	public function testRefusesToLeaveTheMediaFolder(string $action, string $path): void
	{
		$media = new Media();

		$this->refuses(static fn() => match ($action)
		{
			'read'   => $media->readFile($path),
			'create' => $media->createFile($path, 'eA=='),
			'update' => $media->updateFile($path, 'eA=='),
			'delete' => $media->deleteFile($path),
			'list'   => $media->listFiles($path),
		});
	}

	public static function goodPaths(): array
	{
		return [
			['local-images:/a b/..c..png', 'local-images:/a%20b/..c..png'],
			['local-images:/a%20b.png', 'local-images:/a%20b.png'],
			['a?b#c.png', 'a%3Fb%23c.png'],
		];
	}

	#[DataProvider('goodPaths')]
	public function testAcceptsOtherPaths(string $path, string $address): void
	{
		$this->mockHttp->expects($this->once())->method('delete')
			->with('https://example.com/api/index.php/v1/media/files/' . $address)->willReturn(createJoomlaResponse(204, ''));

		$this->assertTrue((new Media())->deleteFile($path));
	}
}
