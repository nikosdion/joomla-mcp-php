<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

/**
 * Keeping and deleting earlier versions of an article.
 */
final class ContentHistoryTest extends IntegrationTestCase
{
	private function article(): int
	{
		$id = (int) self::call('content_articles_create', [
			'title' => 'History ' . bin2hex(random_bytes(4)), 'catId' => 2, 'introText' => '<p>1</p>', 'fullText' => '',
		])->data->id;
		$this->afterwards('content_articles_delete', ['id' => $id]);
		$this->afterwards('content_articles_update', ['articleId' => $id, 'state' => -2]);
		self::call('content_articles_update', ['articleId' => $id, 'introText' => '<p>2</p>']);

		return $id;
	}

	/**
	 * @return  array<int, int>  The keep flag of each version
	 */
	private static function versions(int $article): array
	{
		$versions = self::call('contenthistory_list', ['resource' => 'content/articles', 'itemId' => $article])->data;

		return array_combine(
			array_map(static fn(object $version): int => (int) $version->id, $versions),
			array_map(static fn(object $version): int => (int) $version->attributes->keep_forever, $versions)
		);
	}

	public function testKeepAndDelete(): void
	{
		$article  = $this->article();
		$versions = self::versions($article);
		$this->assertCount(2, $versions);
		[$old, $new] = [min(array_keys($versions)), max(array_keys($versions))];
		$arguments = ['resource' => 'content/articles', 'itemId' => $article, 'versionId' => $old];

		$this->assertSame(1, (int) self::call('contenthistory_keep', $arguments)->data->attributes->keep_forever);
		$this->assertEquals([$old => 1, $new => 0], self::versions($article));

		// Joomla claims to have deleted it.
		$this->assertStringContainsString('contenthistory_keep', self::callExpectingError('contenthistory_delete', $arguments));
		$this->assertEquals([$old => 1, $new => 0], self::versions($article));

		$this->assertSame(0, (int) self::call('contenthistory_keep', $arguments)->data->attributes->keep_forever);
		$this->assertTrue(self::call('contenthistory_delete', $arguments));
		$this->assertSame([$new => 0], self::versions($article));
	}

	public function testRefusesTheVersionOfAnotherArticle(): void
	{
		[$one, $two] = [$this->article(), $this->article()];
		$before      = self::versions($two);
		$arguments   = ['resource' => 'content/articles', 'itemId' => $one, 'versionId' => array_key_first($before)];

		foreach (['keep', 'delete'] as $tool)
		{
			$this->assertStringContainsString('no version', self::callExpectingError('contenthistory_' . $tool, $arguments));
		}

		$this->assertSame($before, self::versions($two));
	}
}
