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
	}

	public function testLanguageStringSearch(): void
	{
		$this->assertTrue(self::call('languages_overrides_cache_refresh'));

		$ids = static fn(array $arguments): array => array_column(self::call('languages_overrides_search', $arguments)->data, 'id');

		$this->assertContains('JCANCEL', $ids(['searchString' => 'JCANCEL', 'searchType' => 'constant']));
		$this->assertNotContains('JCANCEL', $ids(['searchString' => 'JCANCEL']));
	}

	/**
	 * Tool, option, value, the record which must be found (null: there is none), the record which must not, and
	 * optionally the first version of Joomla which has the filter.
	 *
	 * A value which depends on a record is a function.
	 */
	public static function filters(): array
	{
		$search = static fn(Records $records): string => 'Zebra ' . $records->unique;
		$id     = static fn(string $name): Closure => static fn(Records $records): int => (int) $records->id($name);
		$rows   = [
			['banners_clients_list', 'filterSearch', 'Provisioned zebra', 'bannerClient.zebra', 'bannerClient.walrus'],
			['banners_clients_list', 'filterState', 0, 'bannerClient.zebra', 'bannerClient.walrus'],
			['banners_list', 'filterSearch', 'Provisioned zebra', 'banner.zebra', 'banner.walrus'],
			['banners_list', 'filterState', 0, 'banner.zebra', 'banner.walrus'],
			['banners_list', 'filterCategory', $id('bannerParent.zebra'), 'banner.zebra', 'banner.walrus'],
			['banners_list', 'filterClient', $id('bannerClient.zebra'), 'banner.zebra', 'banner.walrus'],
			['contact_list', 'filterSearch', $search, 'contact.zebra', 'contact.walrus'],
			['contact_list', 'filterState', 0, 'contact.zebra', 'contact.walrus'],
			['contact_list', 'filterCategory', $id('contactCategory.zebra'), 'contact.zebra', 'contact.walrus'],
			['contact_list', 'filterLanguage', 'en-GB', 'contact.zebra', 'contact.walrus'],
			['content_articles_list', 'filterAuthor', static fn(): int => self::$site->customerId, 'article.zebra', 'article.walrus'],
			['content_articles_list', 'filterCategory', $id('contentCategory.zebra'), 'article.zebra', 'article.walrus'],
			['content_articles_list', 'filterState', 0, 'article.zebra', 'article.walrus'],
			['content_articles_list', 'filterFeatured', 1, 'article.zebra', 'article.walrus'],
			['content_articles_list', 'filterTag', static fn(Records $records): array => [(int) $records->id('tag.zebra')], 'article.zebra', 'article.walrus'],
			['content_articles_list', 'filterLanguage', 'en-GB', 'article.zebra', 'article.walrus'],
			['content_articles_list', 'filterSearch', $search, 'article.zebra', 'article.walrus'],
			['fields_groups_list', 'filterSearch', 'Provisioned zebra', 'fieldGroup.zebra', 'fieldGroup.walrus'],
			['fields_groups_list', 'filterState', 0, 'fieldGroup.zebra', 'fieldGroup.walrus'],
			['fields_list', 'filterSearch', 'Provisioned zebra', 'field.zebra', 'field.walrus'],
			['fields_list', 'filterState', 0, 'field.zebra', 'field.walrus'],
			['installer_extensions_list', 'filterSearch', 'cassiopeia', 'extension.template', 'extension.component'],
			['installer_extensions_list', 'filterType', 'template', 'extension.template', 'extension.component'],
			['installer_extensions_list', 'filterState', 0, 'extension.disabled', 'extension.enabled'],
			['languages_content_list', 'filterState', 0, 'contentLanguage.zebra', 'contentLanguage.walrus'],
			['languages_overrides_admin_list', 'filterSearch', $search, 'adminOverride.zebra', 'adminOverride.walrus'],
			['languages_overrides_site_list', 'filterSearch', $search, 'siteOverride.zebra', 'siteOverride.walrus'],
			// Joomla lists the site's menus here, whichever it is asked for.
			['menus_adminmenus_list', 'filterSearch', $search, 'siteMenu.zebra', 'siteMenu.walrus'],
			['menus_sitemenus_list', 'filterSearch', $search, 'siteMenu.zebra', 'siteMenu.walrus'],
			['messages_list', 'filterState', 1, 'message.zebra', 'message.walrus'],
			['newsfeeds_list', 'filterSearch', 'Provisioned zebra', 'newsfeed.zebra', 'newsfeed.walrus'],
			['newsfeeds_list', 'filterState', 0, 'newsfeed.zebra', 'newsfeed.walrus'],
			['newsfeeds_list', 'filterCategory', $id('newsfeedParent.zebra'), 'newsfeed.zebra', 'newsfeed.walrus'],
			['newsfeeds_list', 'filterLanguage', 'en-GB', 'newsfeed.zebra', 'newsfeed.walrus'],
			['plugins_list', 'filterSearch', 'debug', 'plugin.debug', 'plugin.joomla'],
			['plugins_list', 'filterState', 0, 'plugin.disabled', 'plugin.enabled'],
			['plugins_list', 'filterFolder', 'system', 'plugin.debug', 'plugin.joomla'],
			['plugins_list', 'filterElement', 'debug', 'plugin.debug', 'plugin.joomla'],
			['privacy_consents_list', 'filterState', 0, 'privacyConsent.zebra', 'privacyConsent.walrus'],
			['privacy_requests_list', 'filterState', 2, 'privacyRequest.zebra', 'privacyRequest.walrus'],
			['redirects_list', 'filterSearch', static fn(Records $records): string => 'zebra-' . $records->unique, 'redirect.zebra', 'redirect.walrus'],
			['redirects_list', 'filterState', 0, 'redirect.zebra', 'redirect.walrus'],
			['tags_list', 'filterSearch', $search, 'tag.zebra', 'tag.walrus'],
			['tags_list', 'filterState', 0, 'tag.zebra', 'tag.walrus'],
			['tags_list', 'filterLanguage', 'en-GB', 'tag.zebra', 'tag.walrus'],
			['templates_adminstyles_list', 'filterSearch', 'Provisioned zebra', 'adminStyle.zebra', 'adminStyle.walrus'],
			['templates_adminstyles_list', 'filterTemplate', 'cassiopeia', null, 'adminStyle.walrus'],
			['templates_sitestyles_list', 'filterSearch', 'Provisioned zebra', 'siteStyle.zebra', 'siteStyle.walrus'],
			['templates_sitestyles_list', 'filterTemplate', 'atum', null, 'siteStyle.walrus'],
			['users_groups_list', 'filterSearch', $search, 'userGroup.zebra', 'userGroup.walrus'],
			['users_levels_list', 'filterSearch', $search, 'accessLevel.zebra', 'accessLevel.walrus'],
			['users_list', 'filterSearch', $search, 'user.zebra', 'user.walrus'],
			// 0 means disabled, and zebra is the disabled one.
			['users_list', 'filterState', 0, 'user.zebra', 'user.walrus'],
			['users_list', 'filterGroup', 3, 'user.zebra', 'user.walrus'],
			['users_list', 'filterRange', 'past_week', 'user.zebra', 'user.old'],
		];

		foreach (['banners' => 'banner', 'contact' => 'contact', 'content' => 'content', 'newsfeeds' => 'newsfeed'] as $prefix => $kind)
		{
			$tool   = $prefix . '_categories_list';
			$rows[] = [$tool, 'filterSearch', $search, $kind . 'Category.zebra', $kind . 'Category.walrus'];
			$rows[] = [$tool, 'filterState', 0, $kind . 'Category.zebra', $kind . 'Category.walrus', '6'];
			$rows[] = [$tool, 'filterLanguage', 'en-GB', $kind . 'Category.zebra', $kind . 'Category.walrus'];
			// Up to this level
			$rows[] = [$tool, 'filterLevel', 1, $kind . 'Category.walrus', $kind . 'Category.zebra'];
		}

		$menus = [
			'menus_siteitems_list'  => ['siteMenuItem', $search, static fn(Records $records): string => 'zebra-' . $records->unique],
			'menus_adminitems_list' => ['adminMenuItem', 'Provisioned zebra', 'admin-zebra'],
		];

		foreach ($menus as $tool => [$kind, $title, $menu])
		{
			$rows[] = [$tool, 'filterSearch', $title, $kind . '.zebra', $kind . '.walrus'];
			$rows[] = [$tool, 'filterState', 0, $kind . '.zebra', $kind . '.walrus'];
			$rows[] = [$tool, 'filterLanguage', 'en-GB', $kind . '.zebra', $kind . '.walrus'];
			$rows[] = [$tool, 'filterMenutype', $menu, $kind . '.zebra', $kind . '.walrus'];
			$rows[] = [$tool, 'filterLevel', 1, $kind . '.walrus', $kind . '.zebra'];
		}

		foreach (['modules_site_list' => 'siteModule', 'modules_admin_list' => 'adminModule'] as $tool => $kind)
		{
			$rows[] = [$tool, 'filterSearch', 'Provisioned zebra', $kind . '.zebra', $kind . '.walrus'];
			$rows[] = [$tool, 'filterState', 0, $kind . '.zebra', $kind . '.walrus'];
			$rows[] = [$tool, 'filterPosition', 'position-zebra', $kind . '.zebra', $kind . '.walrus'];
			$rows[] = [$tool, 'filterModule', 'mod_custom', $kind . '.zebra', $kind . '.walrus'];
			$rows[] = [$tool, 'filterAccess', 2, $kind . '.zebra', $kind . '.walrus'];
		}

		return array_combine(array_map(static fn(array $row): string => $row[0] . ' ' . $row[1], $rows), $rows);
	}

	#[DataProvider('filters')]
	public function testFilter(
		string $tool, string $option, mixed $value, ?string $found, string $leftOut, string $since = '5'
	): void
	{
		if (version_compare(self::$site->joomla, $since, 'lt'))
		{
			$this->markTestSkipped(sprintf('Joomla %s does not have this filter; Joomla %s does.', self::$site->joomla, $since));
		}

		$arguments = self::LISTS[$tool];
		$foundId   = $found === null ? null : self::$records->id($found);
		$leftOutId = self::$records->id($leftOut);
		$value     = $value instanceof Closure ? $value(self::$records) : $value;

		// Without the filter both are there. Otherwise the rest would prove nothing.
		$all = self::listIds($tool, $arguments);
		$this->assertContains($leftOutId, $all, 'The record to leave out is not in the list without a filter.');

		if ($foundId !== null)
		{
			$this->assertContains($foundId, $all, 'The record to find is not in the list without a filter.');
		}

		$filtered = self::listIds($tool, $arguments + [$option => $value]);
		$this->assertNotContains($leftOutId, $filtered, 'The filter is ignored.');

		if ($foundId !== null)
		{
			$this->assertContains($foundId, $filtered, 'The filter does not find what it must find.');
		}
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
			// TicketsTest has those.
			if (str_starts_with($name, 'tickets_') || !preg_match('/_(list|search)$/', $name))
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
