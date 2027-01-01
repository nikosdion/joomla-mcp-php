<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

/**
 * Creates, reads, changes and deletes records.
 */
final class LifecycleTest extends IntegrationTestCase
{
	public function testArticle(): void
	{
		$title = 'Lifecycle Ελληνικά & "quotes" ' . self::$unique;
		$tag   = (int) self::call('tags_create', ['title' => 'Tag of ' . $title, 'description' => ''])->data->id;
		$id    = (int) self::call('content_articles_create', [
			'title' => $title, 'catId' => 2, 'introText' => '<p>Intro</p>', 'fullText' => '<p>Full</p>', 'state' => 0,
			'tags'  => [$tag],
		])->data->id;
		$this->afterwards('content_articles_delete', ['id' => $id]);
		$this->afterwards('content_articles_update', ['articleId' => $id, 'state' => -2]);

		$article = self::call('content_articles_read', ['id' => $id])->data;
		$this->assertSame((string) $id, (string) $article->id);
		$this->assertSame($title, $article->attributes->title);
		$this->assertSame(0, (int) $article->attributes->state);

		foreach ([['title' => $title . ' changed'], ['title' => $title . ' again', 'catId' => 2]] as $change)
		{
			self::call('content_articles_update', ['articleId' => $id] + $change);
			$article = self::call('content_articles_read', ['id' => $id])->data;
			$this->assertSame($change['title'], $article->attributes->title);
			// The rest is as it was.
			$this->assertStringContainsString('Intro', $article->attributes->text);
			$this->assertStringContainsString('Full', $article->attributes->text);
			$this->assertSame([(string) $tag], array_map('strval', array_keys((array) $article->attributes->tags)));
		}

		self::call('content_articles_update', ['articleId' => $id, 'state' => -2]);
		self::call('content_articles_delete', ['id' => $id]);
		self::callExpectingError('content_articles_read', ['id' => $id]);
	}

	public function testTag(): void
	{
		$title = 'Lifecycle tag ' . self::$unique;
		$id    = (int) self::call('tags_create', ['title' => $title, 'published' => 0, 'description' => ''])->data->id;
		$this->afterwards('tags_delete', ['id' => $id]);
		$this->afterwards('tags_update', ['id' => $id, 'published' => -2]);

		$this->assertSame($title, self::call('tags_read', ['id' => $id])->data->attributes->title);

		self::call('tags_update', ['id' => $id, 'title' => $title . ' changed']);
		$this->assertSame($title . ' changed', self::call('tags_read', ['id' => $id])->data->attributes->title);

		self::call('tags_update', ['id' => $id, 'published' => -2]);
		self::call('tags_delete', ['id' => $id]);
		self::callExpectingError('tags_read', ['id' => $id]);
	}

	public function testBannerKeepsItsOptions(): void
	{
		$category = (int) self::call('banners_categories_create', ['title' => 'Banner options ' . self::$unique])->data->id;
		$this->afterwards('banners_categories_delete', ['id' => $category]);
		$image    = ['imageurl' => 'images/banners/banner.png', 'width' => 468, 'height' => 60, 'alt' => 'Before'];
		$id       = (int) self::call('banners_create', ['name' => 'Options ' . self::$unique, 'catId' => $category, 'params' => $image])->data->id;
		$this->afterwards('banners_delete', ['id' => $id]);
		$stored   = static fn(): array => (array) self::call('banners_read', ['id' => $id])->data->attributes->params;

		self::call('banners_update', ['id' => $id, 'description' => 'Changed']);
		$this->assertEquals($image, $stored());

		foreach ([['alt' => 'Object'], json_encode(['alt' => 'Text'])] as $params)
		{
			self::call('banners_update', ['id' => $id, 'params' => $params]);
			$this->assertEquals(['alt' => is_array($params) ? 'Object' : 'Text'] + $image, $stored());
		}
	}

	public function testReadsUsers(): void
	{
		$this->assertContains((string) self::$site->adminId, self::listIds('users_list'));
		$this->assertSame(
			'customer',
			self::call('users_read', ['id' => self::$site->customerId])->data->attributes->username
		);
	}

	public function testReadsConfiguration(): void
	{
		$this->assertNotEmpty(self::call('config_application_read')->data);
		$this->assertNotEmpty(self::call('config_component_read', ['componentName' => 'com_content'])->data);
	}
}
