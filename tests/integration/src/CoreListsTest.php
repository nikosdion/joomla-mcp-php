<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every list tool of core Joomla works, and every filter it offers really filters.
 *
 * Joomla silently ignores a filter it does not know, so a filter which is only sent proves nothing. Each one is tried on
 * a record it must find and on another one it must leave out.
 */
final class CoreListsTest extends IntegrationTestCase
{
	/** The tools which list something, and the arguments they cannot do without */
	private const LISTS = [
		'banners_categories_list'        => [],
		'banners_clients_list'           => [],
		'banners_list'                   => [],
		'contact_categories_list'        => [],
		'contact_list'                   => [],
		'content_articles_list'          => [],
		'content_categories_list'        => [],
		'contenthistory_list'            => ['resource' => 'content/articles', 'itemId' => 'article.zebra'],
		'fields_groups_list'             => ['context' => 'content/articles'],
		'fields_list'                    => ['context' => 'content/articles'],
		'installer_extensions_list'      => [],
		'languages_content_list'         => [],
		'languages_overrides_admin_list' => ['language' => 'en-GB'],
		'languages_overrides_search'     => ['searchString' => 'JSAVE', 'searchType' => 'constant'],
		'languages_overrides_site_list'  => ['language' => 'en-GB'],
		'languages_packages_list'        => [],
		'media_adapters_list'            => [],
		'media_files_list'               => [],
		'menus_adminitems_list'          => [],
		'menus_adminmenus_list'          => [],
		'menus_siteitems_list'           => [],
		'menus_sitemenus_list'           => [],
		'messages_list'                  => [],
		'modules_admin_list'             => [],
		'modules_site_list'              => [],
		'newsfeeds_categories_list'      => [],
		'newsfeeds_list'                 => [],
		'plugins_list'                   => [],
		'privacy_consents_list'          => [],
		'privacy_requests_list'          => [],
		'redirects_list'                 => [],
		'tags_list'                      => [],
		'templates_adminstyles_list'     => [],
		'templates_sitestyles_list'      => [],
		'users_groups_list'              => [],
		'users_levels_list'              => [],
		'users_list'                     => [],
	];

	/** A record which must be in the list; "zebra" is the unpublished one */
	private const LISTED = [
		'banners_categories_list'        => 'bannerCategory.zebra',
		'banners_clients_list'           => 'bannerClient.zebra',
		'banners_list'                   => 'banner.zebra',
		'contact_categories_list'        => 'contactCategory.zebra',
		'contact_list'                   => 'contact.zebra',
		'content_articles_list'          => 'article.zebra',
		'content_categories_list'        => 'contentCategory.zebra',
		'fields_groups_list'             => 'fieldGroup.zebra',
		'fields_list'                    => 'field.zebra',
		'installer_extensions_list'      => 'extension.disabled',
		'languages_content_list'         => 'contentLanguage.zebra',
		'languages_overrides_admin_list' => 'adminOverride.zebra',
		'languages_overrides_site_list'  => 'siteOverride.zebra',
		'menus_adminitems_list'          => 'adminMenuItem.zebra',
		'menus_siteitems_list'           => 'siteMenuItem.zebra',
		'menus_sitemenus_list'           => 'siteMenu.zebra',
		'messages_list'                  => 'message.zebra',
		'modules_admin_list'             => 'adminModule.zebra',
		'modules_site_list'              => 'siteModule.zebra',
		'newsfeeds_categories_list'      => 'newsfeedCategory.zebra',
		'newsfeeds_list'                 => 'newsfeed.zebra',
		'plugins_list'                   => 'plugin.disabled',
		'privacy_consents_list'          => 'privacyConsent.zebra',
		'privacy_requests_list'          => 'privacyRequest.zebra',
		'redirects_list'                 => 'redirect.zebra',
		'tags_list'                      => 'tag.zebra',
		'templates_adminstyles_list'     => 'adminStyle.zebra',
		'templates_sitestyles_list'      => 'siteStyle.zebra',
		'users_groups_list'              => 'userGroup.zebra',
		'users_levels_list'              => 'accessLevel.zebra',
		'users_list'                     => 'user.zebra',
	];

	private static Records $records;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		self::$records = new Records(self::call(...), self::$site, self::$unique);
	}

	public static function lists(): array
	{
		return array_combine(
			array_keys(self::LISTS),
			array_map(static fn(string $tool, array $arguments): array => [$tool, $arguments], array_keys(self::LISTS), self::LISTS)
		);
	}

	#[DataProvider('lists')]
	public function testList(string $tool, array $arguments): void
	{
		if (isset($arguments['itemId']))
		{
			$arguments['itemId'] = (int) self::$records->id($arguments['itemId']);
		}

		$this->assertIsArray(self::call($tool, $arguments)->data);

		if (isset(self::LISTED[$tool]))
		{
			$id = self::$records->id(self::LISTED[$tool]);
			$this->assertContains($id, self::listIds($tool, $arguments));
		}
	}

	public function testLanguageStringSearch(): void
	{
		$this->assertTrue(self::call('languages_overrides_cache_refresh'));

		$ids = static fn(array $arguments): array => array_column(self::call('languages_overrides_search', $arguments)->data, 'id');

		$this->assertContains('JCANCEL', $ids(['searchString' => 'JCANCEL', 'searchType' => 'constant']));
		$this->assertNotContains('JCANCEL', $ids(['searchString' => 'JCANCEL']));
	}

	/**
	 * Tool, option, value, the record which must be found, the record which must not, and optionally the first version of
	 * Joomla which has the filter.
	 *
	 * A value which depends on a record is a function.
	 */
	public static function filters(): array
	{
		$search = static fn(Records $records): string => 'Zebra ' . $records->unique;
		$rows   = [
			['banners_list', 'filterState', 0, 'banner.zebra', 'banner.walrus', '6.1'],
			['content_articles_list', 'filterAuthor', static fn(): int => self::$site->customerId, 'article.zebra', 'article.walrus'],
			['content_articles_list', 'filterCategory', static fn(Records $records): int => (int) $records->id('contentCategory.zebra'), 'article.zebra', 'article.walrus'],
			['content_articles_list', 'filterState', 0, 'article.zebra', 'article.walrus'],
			['content_articles_list', 'filterFeatured', 1, 'article.zebra', 'article.walrus'],
			['content_articles_list', 'filterTag', static fn(Records $records): array => [(int) $records->id('tag.zebra')], 'article.zebra', 'article.walrus'],
			['content_articles_list', 'filterLanguage', 'en-GB', 'article.zebra', 'article.walrus'],
			['content_articles_list', 'filterSearch', $search, 'article.zebra', 'article.walrus'],
			['installer_extensions_list', 'filterType', 'template', 'extension.template', 'extension.component'],
			['installer_extensions_list', 'filterState', 0, 'extension.disabled', 'extension.enabled'],
			['menus_adminitems_list', 'filterMenutype', 'admin-zebra', 'adminMenuItem.zebra', 'adminMenuItem.walrus'],
			['menus_siteitems_list', 'filterMenutype', static fn(Records $records): string => 'zebra-' . $records->unique, 'siteMenuItem.zebra', 'siteMenuItem.walrus'],
			['plugins_list', 'filterSearch', 'debug', 'plugin.debug', 'plugin.joomla'],
			['plugins_list', 'filterState', 0, 'plugin.disabled', 'plugin.enabled'],
			['plugins_list', 'filterFolder', 'system', 'plugin.debug', 'plugin.joomla'],
			['plugins_list', 'filterElement', 'debug', 'plugin.debug', 'plugin.joomla'],
			['tags_list', 'filterSearch', $search, 'tag.zebra', 'tag.walrus'],
			['users_list', 'filterSearch', $search, 'user.zebra', 'user.walrus'],
			// 0 means disabled, and zebra is the disabled one.
			['users_list', 'filterState', 0, 'user.zebra', 'user.walrus'],
			['users_list', 'filterGroup', 3, 'user.zebra', 'user.walrus'],
		];

		foreach (['banners' => 'banner', 'contact' => 'contact', 'content' => 'content', 'newsfeeds' => 'newsfeed'] as $prefix => $kind)
		{
			$tool   = $prefix . '_categories_list';
			$rows[] = [$tool, 'filterSearch', $search, $kind . 'Category.zebra', $kind . 'Category.walrus'];
			$rows[] = [$tool, 'filterState', 0, $kind . 'Category.zebra', $kind . 'Category.walrus', '6.2'];
		}

		return array_combine(array_map(static fn(array $row): string => $row[0] . ' ' . $row[1], $rows), $rows);
	}

	#[DataProvider('filters')]
	public function testFilter(
		string $tool, string $option, mixed $value, string $found, string $leftOut, string $since = '5'
	): void
	{
		if (version_compare(self::$site->joomla, $since, 'lt'))
		{
			$this->markTestSkipped(sprintf('Joomla %s does not have this filter; Joomla %s does.', self::$site->joomla, $since));
		}

		$arguments = self::LISTS[$tool];
		$foundId   = self::$records->id($found);
		$leftOutId = self::$records->id($leftOut);
		$value     = $value instanceof Closure ? $value(self::$records) : $value;

		// Without the filter both are there. Otherwise the rest would prove nothing.
		$all = self::listIds($tool, $arguments);
		$this->assertContains($leftOutId, $all, 'The record to leave out is not in the list without a filter.');
		$this->assertContains($foundId, $all, 'The record to find is not in the list without a filter.');

		$filtered = self::listIds($tool, $arguments + [$option => $value]);
		$this->assertNotContains($leftOutId, $filtered, 'The filter is ignored.');
		$this->assertContains($foundId, $filtered, 'The filter does not find what it must find.');
	}

	/**
	 * A new list tool, or a new option of one, needs a row in the tables above.
	 */
	public function testEveryListAndFilterIsTested(): void
	{
		$tested = array_keys(self::filters());
		$lists  = [];
		$forgot = [];

		foreach (self::$mcp->listTools() as $name => $tool)
		{
			// TicketsTest and PaddleTest have those.
			if (preg_match('/^(tickets|paddle)_/', $name) || !preg_match('/_(list|search)$/', $name))
			{
				continue;
			}

			$lists[] = $name;

			foreach (array_keys((array) ($tool->inputSchema->properties ?? [])) as $option)
			{
				if (preg_match('/^(filter|order)/', $option) && !in_array($name . ' ' . $option, $tested, true))
				{
					$forgot[] = $name . ' ' . $option;
				}
			}
		}

		$this->assertEqualsCanonicalizing(array_keys(self::LISTS), $lists);
		$this->assertSame([], $forgot, 'These options are not tested.');
	}
}
