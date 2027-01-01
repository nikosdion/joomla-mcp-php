<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

/**
 * Media files in every folder Joomla offers, not only in its default one.
 */
final class MediaTest extends IntegrationTestCase
{
	/** The smallest PNG image, and the same one with something after its end */
	private const IMAGE = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
	private const OTHER = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggm1vcmU=';

	private static function paths(array $arguments): array
	{
		return array_map(static fn(object $file): string => $file->attributes->path, self::call('media_files_list', $arguments)->data);
	}

	public function testListsAnAdapter(): void
	{
		foreach ([
			['adapter' => 'local-images'], ['adapter' => 'local-images', 'path' => '/'], ['path' => 'local-images:/'],
			['adapter' => 'local-images', 'path' => 'local-images:/'],
		] as $arguments)
		{
			$this->assertContains('local-images:/banners', self::paths($arguments));
		}

		foreach (['banners', '/banners'] as $path)
		{
			$this->assertContains('local-images:/banners/banner.jpg', self::paths(['adapter' => 'local-images', 'path' => $path]));
		}

		$this->assertNotContains('local-images:/banners', self::paths(['adapter' => 'local-files']));
		$this->assertStringContainsString(
			'local-files', self::callExpectingError('media_files_list', ['adapter' => 'local-files', 'path' => 'local-images:/banners'])
		);
	}

	public function testUpdatesFilesInEveryFolder(): void
	{
		foreach (['local-images:/', 'local-images:/banners/', 'local-files:/', '/'] as $folder)
		{
			$path = $folder . 'update ' . self::$unique . '.png';
			self::call('media_files_create', ['path' => $path, 'content' => self::IMAGE]);
			$url = str_replace(' ', '%20', $path);
			$this->afterwards('media_files_delete', ['path' => $url]);

			foreach ([$path => self::OTHER, $url => self::IMAGE] as $form => $content)
			{
				self::call('media_files_update', ['path' => $form, 'content' => $content]);
				$this->assertSame(strlen(base64_decode($content)), self::call('media_files_read', ['path' => $form])->data->attributes->size, $form);
			}

			$this->assertTrue(self::call('media_files_delete', ['path' => $path]));
			self::callExpectingError('media_files_read', ['path' => $path]);
		}
	}
}
