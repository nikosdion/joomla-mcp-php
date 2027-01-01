<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

/**
 * Language overrides: creating, changing and reading the administrator's, reading only the site's.
 */
final class LanguageOverridesTest extends IntegrationTestCase
{
	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		// Joomla 6 loses an override when two are saved in the same second. Our server prevents that for its own changes, but
		// the server of the previous test class may have made one just now.
		sleep(1);
	}

	/**
	 * Creates administrator overrides, one right after the other.
	 *
	 * @param   array<string, string>  $values  By a short name
	 *
	 * @return  array<string, string>  Their keys, by the same name
	 */
	private function create(array $values): array
	{
		$keys = [];

		foreach ($values as $name => $value)
		{
			$keys[$name] = 'COM_TEST_' . $name . '_' . strtoupper(self::$unique . bin2hex(random_bytes(2)));

			$override = self::call(
				'languages_overrides_admin_create', ['language' => 'en-GB', 'key' => $keys[$name], 'value' => $value]
			)->data;
			$this->assertSame($keys[$name], $override->id);
			$this->assertSame($value, $override->attributes->value);
		}

		return $keys;
	}

	/**
	 * @return  array<string, string>  Texts by key
	 */
	private function overrides(string $client = 'admin'): array
	{
		$list = self::call("languages_overrides_{$client}_list", ['language' => 'en-GB', 'pageLimit' => 1000])->data;

		return array_combine(
			array_column($list, 'id'),
			array_map(static fn(object $override): string => $override->attributes->value, $list)
		);
	}

	public function testKeepsOverridesCreatedInARow(): void
	{
		$before = $this->overrides();
		$keys   = $this->create(['ONE' => 'First', 'TWO' => 'Second', 'THREE' => 'Third']);

		$this->assertEquals(
			$before + [$keys['ONE'] => 'First', $keys['TWO'] => 'Second', $keys['THREE'] => 'Third'],
			$this->overrides()
		);
	}

	public function testUpdate(): void
	{
		$keys  = $this->create(['CHANGED' => 'Old', 'KEPT' => 'Kept']);
		$all   = $this->overrides();
		$value = 'New Ελληνικά "quotes" & <b class="x">it\'s</b>';

		$override = self::call(
			'languages_overrides_admin_update', ['language' => 'en-GB', 'key' => $keys['CHANGED'], 'value' => $value]
		)->data;

		$this->assertSame($keys['CHANGED'], $override->id);
		$this->assertSame($value, $override->attributes->value);
		$this->assertEquals([$keys['CHANGED'] => $value] + $all, $this->overrides());
		$this->assertSame(
			$value,
			self::call('languages_overrides_admin_read', ['language' => 'en-GB', 'key' => $keys['CHANGED']])
				->data->attributes->value
		);
	}

	public function testMissingOverride(): void
	{
		$arguments = ['language' => 'en-GB', 'key' => 'COM_TEST_MISSING_' . strtoupper(self::$unique)];
		$before    = $this->overrides();

		foreach (['read' => [], 'update' => ['value' => 'New']] as $tool => $more)
		{
			$this->assertStringContainsString(
				'no override', self::callExpectingError("languages_overrides_admin_{$tool}", $arguments + $more)
			);
		}

		$this->assertEquals($before, $this->overrides());
	}

	/**
	 * Joomla answers every request to delete an override with an error.
	 */
	public function testDoesNotOfferToDeleteOverrides(): void
	{
		$this->assertSame([], preg_grep('/^languages_overrides_.*_delete$/', array_keys(self::$mcp->listTools())));
	}

	/**
	 * Joomla's API saves a site override as an administrator override, and cannot delete one.
	 */
	public function testSiteOverridesCanOnlyBeRead(): void
	{
		$this->assertEqualsCanonicalizing(
			['languages_overrides_site_list', 'languages_overrides_site_read'],
			array_values(preg_grep('/^languages_overrides_site_/', array_keys(self::$mcp->listTools())))
		);

		$key = self::$site->records->{'siteOverride.zebra'};
		$this->assertSame([$key => 'Zebra on the site'], $this->overrides('site'));
		$this->assertArrayNotHasKey($key, $this->overrides());
		$this->assertSame(
			'Zebra on the site',
			self::call('languages_overrides_site_read', ['language' => 'en-GB', 'key' => $key])->data->attributes->value
		);
	}
}
