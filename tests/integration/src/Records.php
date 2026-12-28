<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

use Closure;
use RuntimeException;

/**
 * The records the filters are tried on.
 *
 * Of every kind there is one the filters must find ("zebra") and one they must leave out ("walrus"). The two differ in
 * everything which can be filtered by. Zebra is always the unpublished one, in English, and in a level 2 category.
 *
 * Records are made when a test first asks for them, so that a kind which cannot be made fails its own tests only.
 */
final class Records
{
	/** @var array<string, string> */
	private array $ids = [];

	/** @var array<string, \Throwable> */
	private array $failures = [];

	/**
	 * @param   Closure(string, array): mixed  $call    Calls a tool
	 * @param   object                         $site    What docker/run.sh provisioned
	 * @param   string                         $unique  Goes into every name
	 */
	public function __construct(private readonly Closure $call, private readonly object $site, public readonly string $unique)
	{
		// Those our tools cannot make.
		foreach ($site->records as $name => $id)
		{
			$this->ids[$name] = (string) $id;
		}
	}

	/**
	 * Returns the ID of a record.
	 *
	 * @param   string  $name  The kind and the name of the record, e.g. "tag.zebra"
	 */
	public function id(string $name): string
	{
		[$kind] = explode('.', $name, 2);

		if (isset($this->failures[$kind]))
		{
			throw $this->failures[$kind];
		}

		if (!isset($this->ids[$name]))
		{
			try
			{
				foreach ($this->$kind() as $record => $id)
				{
					$this->ids[$kind . '.' . $record] = (string) $id;
				}
			}
			catch (\Throwable $e)
			{
				throw $this->failures[$kind] = $e;
			}
		}

		return $this->ids[$name] ?? throw new RuntimeException('There is no record ' . $name);
	}

	private function create(string $tool, array $arguments): int|string
	{
		return ($this->call)($tool, $arguments)->data->id;
	}

	/**
	 * Finds a record which came with Joomla.
	 */
	private function find(string $tool, Closure $matches): string
	{
		foreach (($this->call)($tool, ['pageLimit' => 1000])->data as $item)
		{
			if ($matches($item->attributes))
			{
				return (string) $item->id;
			}
		}

		throw new RuntimeException('No record of ' . $tool . ' is what the test needs.');
	}

	private function categories(string $prefix): array
	{
		$create = $prefix . '_categories_create';
		$parent = (int) $this->create($create, ['title' => "Parent {$this->unique}", 'published' => 1]);

		return [
			'zebra'  => $this->create($create, [
				'title' => "Zebra {$this->unique}", 'published' => 0, 'language' => 'en-GB', 'parentId' => $parent,
			]),
			'walrus' => $this->create($create, ['title' => "Walrus {$this->unique}", 'published' => 1, 'language' => '*']),
		];
	}

	private function contentCategory(): array
	{
		return $this->categories('content');
	}

	private function contactCategory(): array
	{
		return $this->categories('contact');
	}

	private function bannerCategory(): array
	{
		return $this->categories('banners');
	}

	private function newsfeedCategory(): array
	{
		return $this->categories('newsfeeds');
	}

	private function tag(): array
	{
		return [
			'zebra'  => $this->create('tags_create', ['title' => "Zebra {$this->unique}", 'published' => 0, 'language' => 'en-GB', 'description' => '']),
			'walrus' => $this->create('tags_create', ['title' => "Walrus {$this->unique}", 'published' => 1, 'language' => '*', 'description' => '']),
		];
	}

	private function article(): array
	{
		return [
			'zebra'  => $this->create('content_articles_create', [
				'title'     => "Zebra {$this->unique}", 'catId' => (int) $this->id('contentCategory.zebra'),
				'introText' => 'Text', 'fullText' => '', 'state' => 0, 'language' => 'en-GB', 'featured' => true,
				'createdBy' => $this->site->customerId, 'tags' => [(int) $this->id('tag.zebra')],
			]),
			'walrus' => $this->create('content_articles_create', [
				'title'     => "Walrus {$this->unique}", 'catId' => (int) $this->id('contentCategory.walrus'),
				'introText' => 'Text', 'fullText' => '', 'state' => 1, 'language' => '*', 'featured' => false,
				'createdBy' => $this->site->adminId,
			]),
		];
	}

	private function contact(): array
	{
		return [
			'zebra'  => $this->create('contact_create', [
				'name'     => "Zebra {$this->unique}", 'catId' => (int) $this->id('contactCategory.zebra'), 'published' => 0,
				'language' => 'en-GB',
			]),
			'walrus' => $this->create('contact_create', [
				'name'     => "Walrus {$this->unique}", 'catId' => (int) $this->id('contactCategory.walrus'), 'published' => 1,
				'language' => '*',
			]),
		];
	}

	private function redirect(): array
	{
		$create = fn(string $name, int $published) => $this->create('redirects_create', [
			'oldUrl'    => "https://www.example.test/{$name}-{$this->unique}", 'newUrl' => 'https://www.example.test/',
			'published' => $published,
		]);

		return ['zebra' => $create('zebra', 0), 'walrus' => $create('walrus', 1)];
	}

	private function user(): array
	{
		$create = fn(string $name, int $block, int $group) => $this->create('users_create', [
			'name'  => "{$name} {$this->unique}", 'username' => "{$name}-{$this->unique}",
			'email' => "{$name}-{$this->unique}@example.test", 'password' => 'End2End-Test-Passw0rd', 'block' => $block,
			'groups' => [$group],
		]);

		return [
			'zebra'  => $create('Zebra', 1, 3),
			'walrus' => $create('Walrus', 0, 2),
			// Registered two years ago
			'old'    => $this->site->customerId,
		];
	}

	private function userGroup(): array
	{
		return [
			'zebra'  => $this->create('users_groups_create', ['title' => "Zebra {$this->unique}", 'parentId' => 1]),
			'walrus' => $this->create('users_groups_create', ['title' => "Walrus {$this->unique}", 'parentId' => 1]),
		];
	}

	private function accessLevel(): array
	{
		return [
			'zebra'  => $this->create('users_levels_create', ['title' => "Zebra {$this->unique}", 'rules' => [8]]),
			'walrus' => $this->create('users_levels_create', ['title' => "Walrus {$this->unique}", 'rules' => [8]]),
		];
	}

	private function siteMenu(): array
	{
		$create = fn(string $name) => $this->create('menus_sitemenus_create', [
			'title' => "{$name} {$this->unique}", 'menutype' => strtolower($name) . '-' . $this->unique,
		]);

		return ['zebra' => $create('Zebra'), 'walrus' => $create('Walrus')];
	}

	private function siteMenuItem(): array
	{
		$this->id('siteMenu.zebra');

		$create = fn(array $arguments) => $this->create('menus_siteitems_create', $arguments + [
			'type' => 'url', 'link' => 'https://www.example.test/',
		]);
		$parent = (int) $create(['title' => "Parent {$this->unique}", 'menutype' => "zebra-{$this->unique}", 'published' => 1]);

		return [
			'zebra'  => $create([
				'title'    => "Zebra {$this->unique}", 'menutype' => "zebra-{$this->unique}", 'published' => 0,
				'language' => 'en-GB', 'parentId' => $parent,
			]),
			'walrus' => $create([
				'title'    => "Walrus {$this->unique}", 'menutype' => "walrus-{$this->unique}", 'published' => 1,
				'language' => '*',
			]),
		];
	}

	private function overrides(string $prefix): array
	{
		$ids = [];

		foreach (['zebra', 'walrus'] as $name)
		{
			$ids[$name] = strtoupper("COM_TEST_{$name}_{$this->unique}");
			($this->call)($prefix . '_create', [
				'language' => 'en-GB', 'key' => $ids[$name], 'value' => ucfirst($name) . ' ' . $this->unique,
			]);
		}

		return $ids;
	}

	private function siteOverride(): array
	{
		return $this->overrides('languages_overrides_site');
	}

	private function adminOverride(): array
	{
		return $this->overrides('languages_overrides_admin');
	}

	private function plugin(): array
	{
		return [
			'disabled' => $this->find('plugins_list', static fn(object $p): bool => (int) $p->enabled === 0),
			'enabled'  => $this->find('plugins_list', static fn(object $p): bool => (int) $p->enabled === 1),
			'debug'    => $this->find('plugins_list', static fn(object $p): bool => $p->folder === 'system' && $p->element === 'debug'),
			'joomla'   => $this->find('plugins_list', static fn(object $p): bool => $p->folder === 'content' && $p->element === 'joomla'),
		];
	}

	private function extension(): array
	{
		return [
			'disabled'  => $this->find('installer_extensions_list', static fn(object $e): bool => (int) $e->status === 0),
			'enabled'   => $this->find('installer_extensions_list', static fn(object $e): bool => (int) $e->status === 1),
			'template'  => $this->find('installer_extensions_list', static fn(object $e): bool => $e->type === 'template' && stripos($e->name, 'cassiopeia') !== false),
			'component' => $this->find('installer_extensions_list', static fn(object $e): bool => $e->type === 'component'),
		];
	}
}
