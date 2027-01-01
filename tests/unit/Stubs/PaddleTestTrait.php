<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Unit\Stubs;

/**
 * Skips the tests of the Paddle tools unless E2E_PADDLE is 1 in tests/integration/docker/.env.
 *
 * These tools are for the com_paddle component, which only exists on Akeeba's own site.
 */
trait PaddleTestTrait
{
	use TestContainerTrait;

	protected function setUp(): void
	{
		if (!self::isPaddleTested())
		{
			$this->markTestSkipped('The Paddle tools are not tested. Set E2E_PADDLE=1 in tests/integration/docker/.env.');
		}

		$this->setUpTestContainer();
	}

	protected function tearDown(): void
	{
		if (self::isPaddleTested())
		{
			$this->tearDownTestContainer();
		}
	}

	private static function isPaddleTested(): bool
	{
		$file = dirname(__DIR__, 2) . '/integration/docker/.env';

		return is_file($file) && preg_match('/^E2E_PADDLE=1\s*$/m', (string) file_get_contents($file)) === 1;
	}
}
