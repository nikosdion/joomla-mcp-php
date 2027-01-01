<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

/**
 * Updating Joomla itself.
 *
 * The site must be told that it is registered with the update service of joomla.org. Without that it would try to register.
 */
final class JoomlaUpdateTest extends IntegrationTestCase
{
	private const SUBSCRIBED = 2;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		self::automatedUpdates(true);
	}

	public static function tearDownAfterClass(): void
	{
		self::automatedUpdates(false);

		parent::tearDownAfterClass();
	}

	private static function automatedUpdates(bool $on): void
	{
		self::patch('config/com_joomlaupdate', [
			'updatesource' => 'default', 'minimum_stability' => '4', 'autoupdate' => (string) (int) $on,
			'autoupdate_status' => (string) ($on ? self::SUBSCRIBED : 0), 'update_token' => bin2hex(random_bytes(20)),
		]);
	}

	private static function version(): string
	{
		return self::call('joomlaupdate_healthcheck')->data->attributes->cms_version;
	}

	public function testHealthcheck(): void
	{
		$this->assertMatchesRegularExpression('/^[5-9]\.\d+\.\d+/', self::version());
	}

	public function testNeedsAutomatedUpdates(): void
	{
		self::automatedUpdates(false);

		try
		{
			foreach (['healthcheck' => [], 'getupdate' => [], 'install' => ['targetVersion' => '9.9.9']] as $tool => $arguments)
			{
				$this->assertStringContainsString('Automated Updates', self::callExpectingError('joomlaupdate_' . $tool, $arguments));
			}
		}
		finally
		{
			self::automatedUpdates(true);
		}
	}

	public function testRefusesAnotherVersion(): void
	{
		$before = self::version();

		$this->assertStringContainsString('9.9.9', self::callExpectingError('joomlaupdate_install', ['targetVersion' => '9.9.9']));
		$this->assertSame($before, self::version());
	}

	public function testInstallsTheUpdate(): void
	{
		$before = self::version();
		$target = self::call('joomlaupdate_getupdate')->data->attributes->availableUpdate;

		if ($target === null)
		{
			$this->markTestSkipped("There is no update for Joomla $before. Try an older one, e.g. --joomla=6.2.1.");
		}

		$result = self::call('joomlaupdate_install', ['targetVersion' => $target]);
		$this->assertSame([$before, $target], [$result->fromVersion, $result->toVersion]);
		$this->assertSame($target, self::version());
		$this->assertNull(self::call('joomlaupdate_getupdate')->data->attributes->availableUpdate);
		$this->assertNotEmpty(self::call('content_categories_list')->data);
	}
}
