<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every create tool of core Joomla works with nothing but its required arguments.
 *
 * Joomla's database is in strict mode, and many columns have no default value. Creating a record fails when Joomla gets
 * no value for one of them.
 */
final class CreateToolsTest extends IntegrationTestCase
{
	/** Create tools which are not tested here. */
	private const TESTED_ELSEWHERE = [
		'fields_create',
		'fields_groups_create',
		'languages_overrides_admin_create',
		'languages_overrides_site_create',
		'messages_create',
		'modules_admin_create',
		'modules_site_create',
		'templates_adminstyles_create',
		'templates_sitestyles_create',
	];

	/** The smallest PNG image. Joomla only accepts real files of the types it allows. */
	private const IMAGE = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

	private static Records $records;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		self::$records = new Records(self::call(...), self::$site, self::$unique);
	}

	/**
	 * Tool, its required arguments, and what the new record must have.
	 *
	 * See resolve() for the placeholders.
	 */
	public static function requiredArguments(): array
	{
		$link = 'https://www.example.test/';
		$rows = [
			[
				'banners_clients_create',
				['name' => 'Contact {unique}', 'contactName' => 'Client {unique}'],
				['contact' => 'Contact {unique}', 'name' => 'Client {unique}', 'state' => 1, 'extrainfo' => ''],
			],
			[
				'banners_create',
				['name' => 'Banner {unique}', 'catId' => self::id('bannerCategory.walrus')],
				[
					'name'   => 'Banner {unique}', 'alias' => 'banner-{unique}', 'state' => 1, 'type' => 0, 'description' => '',
					'custombannercode' => '', 'params' => ['imageurl' => '', 'width' => '', 'height' => ''],
				],
			],
			[
				'contact_create',
				['name' => 'Contact {unique}', 'catId' => self::id('contactCategory.walrus')],
				['name' => 'Contact {unique}', 'alias' => 'contact-{unique}', 'access' => 1],
			],
			[
				'content_articles_create',
				[
					'title'     => 'Article {unique}', 'catId' => self::id('contentCategory.walrus'), 'introText' => '<p>Intro</p>',
					'fullText'  => '<p>Full</p>',
				],
				['title' => 'Article {unique}', 'alias' => 'article-{unique}', 'state' => 1, 'access' => 1, 'featured' => 0],
			],
			[
				'languages_content_create',
				['langCode' => 'q{language}', 'title' => 'Language {unique}', 'titleNative' => 'Native {unique}'],
				[
					'lang_code' => 'q{language}', 'title' => 'Language {unique}', 'title_native' => 'Native {unique}',
					'sef'       => static fn(): string => strtolower('q' . self::language()), 'image' => '', 'description' => '',
					'metadesc'  => '', 'published' => 1,
				],
			],
			[
				'media_files_create',
				['path' => 'local-images:/create-{unique}.png', 'content' => self::IMAGE],
				['path' => 'local-images:/create-{unique}.png', 'mime_type' => 'image/png'],
			],
			[
				'menus_adminitems_create',
				['title' => 'Admin item {unique}', 'menutype' => 'admin-walrus', 'type' => 'url', 'link' => $link],
				[
					'title' => 'Admin item {unique}', 'menutype' => 'admin-walrus', 'type' => 'url', 'link' => $link,
					'alias' => 'admin-item-{unique}', 'path' => 'admin-item-{unique}', 'parent_id' => 1, 'published' => 1,
					'client_id' => 1,
				],
			],
			[
				'menus_adminmenus_create',
				['title' => 'Admin menu {unique}', 'menutype' => 'admin-{unique}'],
				['title' => 'Admin menu {unique}', 'menutype' => 'admin-{unique}', 'client_id' => 1],
			],
			[
				'menus_siteitems_create',
				['title' => 'Site item {unique}', 'menutype' => 'mainmenu', 'type' => 'url', 'link' => $link],
				[
					'title' => 'Site item {unique}', 'menutype' => 'mainmenu', 'type' => 'url', 'link' => $link,
					'alias' => 'site-item-{unique}', 'path' => 'site-item-{unique}', 'parent_id' => 1, 'published' => 1,
					'client_id' => 0,
				],
			],
			[
				'menus_sitemenus_create',
				['title' => 'Site menu {unique}', 'menutype' => 'site-{unique}'],
				['title' => 'Site menu {unique}', 'menutype' => 'site-{unique}', 'client_id' => 0],
			],
			[
				'newsfeeds_create',
				['name' => 'Feed {unique}', 'link' => $link . 'feed', 'catId' => self::id('newsfeedCategory.walrus')],
				[
					'name' => 'Feed {unique}', 'alias' => 'feed-{unique}', 'link' => $link . 'feed', 'published' => 1,
					'description' => '', 'metadesc' => '', 'numarticles' => 5, 'cache_time' => 3600,
				],
			],
			[
				'privacy_requests_create',
				['email' => 'request-{unique}@example.test', 'requestType' => 1],
				['email' => 'request-{unique}@example.test', 'request_type' => 'export', 'status' => 0],
			],
			[
				'redirects_create',
				['oldUrl' => $link . '{unique}', 'newUrl' => $link],
				['old_url' => $link . '{unique}', 'new_url' => $link, 'published' => 1, 'header' => 301],
			],
			[
				'tags_create',
				['title' => 'Tag {unique}'],
				['title' => 'Tag {unique}', 'alias' => 'tag-{unique}', 'published' => 1, 'description' => '', 'parent_id' => 1],
			],
			[
				'users_create',
				[
					'name'     => 'User {unique}', 'username' => 'user-{unique}', 'email' => 'user-{unique}@example.test',
					'password' => 'End2End-Test-Passw0rd',
				],
				['name' => 'User {unique}', 'username' => 'user-{unique}', 'block' => 0, 'groups' => [2 => 2]],
			],
			['users_groups_create', ['title' => 'Group {unique}'], ['title' => 'Group {unique}', 'parent_id' => 1]],
			['users_levels_create', ['title' => 'Level {unique}', 'rules' => [8]], ['title' => 'Level {unique}', 'rules' => [8]]],
		];

		foreach (['banners', 'contact', 'content', 'newsfeeds'] as $prefix)
		{
			$rows[] = [
				$prefix . '_categories_create',
				['title' => 'Category {unique}'],
				[
					'title'     => 'Category {unique}', 'alias' => 'category-{unique}', 'extension' => 'com_' . $prefix, 'published' => 1,
					'parent_id' => 1,
				],
			];
		}

		return array_combine(array_column($rows, 0), $rows);
	}

	#[DataProvider('requiredArguments')]
	public function testCreatesWithOnlyTheRequiredArguments(string $tool, array $arguments, array $expected): void
	{
		$this->assertCreates($tool, $arguments, $expected);
	}

	/**
	 * What we send when an argument is left out must not replace what the caller gave.
	 */
	public static function optionalArguments(): array
	{
		$link = 'https://www.example.test/';
		$rows = [
			[
				'banners_clients_create',
				['name' => 'Contact', 'contactName' => 'Full client {unique}', 'extraInfo' => 'Extra'],
				['extrainfo' => 'Extra'],
			],
			[
				'banners_create',
				[
					'name'   => 'Full banner {unique}', 'catId' => self::id('bannerCategory.walrus'), 'type' => '1',
					'description' => '<p>Text</p>', 'customBannerCode' => '<a href="{CLICKURL}" class="x">{NAME}</a>',
					'params' => ['imageurl' => 'images/banners/banner.png', 'width' => 468, 'height' => 60, 'alt' => 'Alternative'],
				],
				[
					'type'   => 1, 'description' => '<p>Text</p>', 'custombannercode' => '<a href="{CLICKURL}" class="x">{NAME}</a>',
					'params' => ['imageurl' => 'images/banners/banner.png', 'width' => 468, 'height' => 60, 'alt' => 'Alternative'],
				],
			],
			[
				'languages_content_create',
				[
					'langCode' => 'r{language}', 'title' => 'Full language {unique}', 'titleNative' => 'Native', 'sef' => 'r-{unique}',
					'image'    => 'af_za', 'metadesc' => 'Meta',
				],
				['sef' => 'r-{unique}', 'image' => 'af_za', 'metadesc' => 'Meta'],
			],
			[
				'newsfeeds_create',
				[
					'name'        => 'Full feed {unique}', 'link' => $link . 'feed', 'catId' => self::id('newsfeedCategory.walrus'),
					'description' => '<p>Text</p>', 'metadesc' => 'Meta', 'numArticles' => 7,
				],
				['description' => '<p>Text</p>', 'metadesc' => 'Meta', 'numarticles' => 7],
			],
			[
				'privacy_requests_create',
				['email' => 'removal-{unique}@example.test', 'requestType' => 2],
				['request_type' => 'remove'],
			],
			['tags_create', ['title' => 'Full tag {unique}', 'description' => '<p>Text</p>'], ['description' => '<p>Text</p>']],
			[
				'users_create',
				[
					'name'     => 'Full user', 'username' => 'full-{unique}', 'email' => 'full-{unique}@example.test',
					'password' => 'End2End-Test-Passw0rd', 'groups' => [3],
				],
				['groups' => [3 => 3]],
			],
		];

		return array_combine(array_column($rows, 0), $rows);
	}

	#[DataProvider('optionalArguments')]
	public function testKeepsTheValuesItIsGiven(string $tool, array $arguments, array $expected): void
	{
		$this->assertCreates($tool, $arguments, $expected);
	}

	/**
	 * Joomla returns a single error, not a list of them, when PHP itself fails. A second menu item with the same alias does
	 * that on some versions; others explain what is wrong.
	 */
	public function testReportsJoomlasOwnErrorMessage(): void
	{
		$arguments = self::resolve([
			'title' => 'Twice {unique}', 'menutype' => 'admin-walrus', 'type' => 'url', 'link' => 'https://www.example.test/',
		]);
		self::call('menus_adminitems_create', $arguments);

		$this->assertStringNotContainsString(
			'Failed to process Joomla API response', self::callExpectingError('menus_adminitems_create', $arguments)
		);
	}

	/**
	 * A new create tool needs a row in requiredArguments().
	 */
	public function testEveryCreateToolIsTested(): void
	{
		$tools = array_filter(
			array_keys(self::$mcp->listTools()),
			// TicketsTest has those.
			static fn(string $name): bool => str_ends_with($name, '_create') && !str_starts_with($name, 'tickets_')
		);

		$this->assertEqualsCanonicalizing(
			array_merge(array_keys(self::requiredArguments()), self::TESTED_ELSEWHERE), array_values($tools)
		);
	}

	/**
	 * Creates a record, reads it back, and checks that it has the expected values.
	 */
	private function assertCreates(string $tool, array $arguments, array $expected): void
	{
		$arguments = self::resolve($arguments);

		// Joomla does not take privacy requests when sending mail is off, as it is on the test site.
		if ($tool === 'privacy_requests_create')
		{
			$this->configure(['mailonline' => true]);
		}

		try
		{
			$created = self::call($tool, $arguments)->data;
		}
		finally
		{
			if ($tool === 'privacy_requests_create')
			{
				$this->configure(['mailonline' => false]);
			}
		}

		$record    = self::call(
			preg_replace('/_create$/', '_read', $tool),
			$tool === 'media_files_create' ? ['path' => $arguments['path']] : ['id' => (int) $created->id]
		)->data;

		// Objects become arrays.
		$attributes = json_decode(json_encode($record->attributes), true);
		$expected   = self::resolve($expected);

		$this->assertSame($expected, array_intersect_key(array_replace($expected, $attributes), $expected));
	}

	/**
	 * Changes the site's configuration. Not with our own tool, which is not what this class tests.
	 */
	private function configure(array $settings): void
	{
		$stream = fopen(self::$site->url . '/api/index.php/v1/config/application', 'r', false, stream_context_create(['http' => [
			'method'        => 'PATCH',
			'header'        => [
				'Authorization: Bearer ' . self::$site->token, 'Accept: application/vnd.api+json', 'Content-Type: application/json',
			],
			'content'       => json_encode($settings),
			'ignore_errors' => true,
		]]));
		$status = stream_get_meta_data($stream)['wrapper_data'][0];
		fclose($stream);

		$this->assertStringContainsString(' 200 ', $status, 'Could not change the configuration of the site.');
	}

	/**
	 * A value which is only known once the tests run.
	 */
	private static function id(string $record): Closure
	{
		return static fn(): int => (int) self::$records->id($record);
	}

	/**
	 * Replaces {unique}, {language} (a made up language code without its first letter), and the values which are functions.
	 */
	private static function resolve(array $values): array
	{
		return array_map(static fn(mixed $value): mixed => match (true)
		{
			$value instanceof Closure => $value(),
			is_string($value)         => str_replace(['{unique}', '{language}'], [self::$unique, self::language()], $value),
			default                   => $value,
		}, $values);
	}

	private static function language(): string
	{
		$letters = strtr(self::$unique, '0123456789', 'ghijklmnop');

		return substr($letters, 0, 2) . '-' . strtoupper(substr($letters, 2, 2));
	}
}
