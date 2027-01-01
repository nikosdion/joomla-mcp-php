<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

/**
 * Changing content languages, and the pages of the list of language packages.
 */
final class LanguagesTest extends IntegrationTestCase
{
	public function testUpdatesContentLanguage(): void
	{
		$letters = strtr(self::$unique, '0123456789', 'ghijklmnop');
		$code    = 's' . substr($letters, 0, 2) . '-' . strtoupper(substr($letters, 2, 2));
		$id      = (int) self::call('languages_content_create', ['langCode' => $code, 'title' => 'Before', 'titleNative' => 'Native'])->data->id;
		$this->afterwards('languages_content_delete', ['id' => $id]);

		$updated = self::call('languages_content_update', ['id' => $id, 'title' => 'After', 'published' => 0])->data->attributes;
		$this->assertSame('After', $updated->title);
		$this->assertSame(0, (int) $updated->published);
		$this->assertSame($code, $updated->lang_code);
		$this->assertEquals($updated, self::call('languages_content_read', ['id' => $id])->data->attributes);
	}

	public function testReportsWhatJoomlaRefuses(): void
	{
		$id = (int) self::call('languages_content_list')->data[0]->id;

		$this->assertStringNotContainsString(
			'Check-in failed', self::callExpectingError('languages_content_update', ['id' => $id, 'langCode' => 'not a language'])
		);
		self::callExpectingError('languages_content_update', ['id' => 99999999, 'title' => 'Missing']);
	}

	public function testPagesOfPackages(): void
	{
		$names = static fn(array $arguments): array => array_map(
			static fn(object $package): string => $package->attributes->element, self::call('languages_packages_list', $arguments)->data
		);
		$all   = $names(['pageLimit' => 1000]);
		$this->assertGreaterThan(40, count($all));

		$this->assertSame(array_slice($all, 0, 20), $names([]));
		$this->assertSame(array_slice($all, 0, 5), $names(['pageLimit' => 5]));
		$this->assertSame(array_slice($all, 5, 5), $names(['pageLimit' => 5, 'pageOffset' => 5]));
		$this->assertSame(array_slice($all, 20, 20), $names(['pageOffset' => 20]));
		$this->assertSame(array_slice($all, -1), $names(['pageLimit' => 5, 'pageOffset' => count($all) - 1]));
		$this->assertSame([], $names(['pageOffset' => count($all)]));
		$this->assertSame(
			(int) ceil(count($all) / 5), (int) self::call('languages_packages_list', ['pageLimit' => 5])->meta->{'total-pages'}
		);
	}
}
