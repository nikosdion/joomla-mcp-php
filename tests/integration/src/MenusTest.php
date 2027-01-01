<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The options of menu items, and aliases: menu items which point to another one.
 */
final class MenusTest extends IntegrationTestCase
{
	public static function clients(): array
	{
		return ['site' => ['menus_siteitems', 'mainmenu'], 'administrator' => ['menus_adminitems', 'admin-walrus']];
	}

	private function create(string $tools, string $menu, array $item): int
	{
		$id = (int) self::call($tools . '_create', $item + ['title' => 'Item ' . bin2hex(random_bytes(4)), 'menutype' => $menu])->data->id;
		$this->afterwards($tools . '_delete', ['id' => $id]);

		return $id;
	}

	private function read(string $tools, int $id): object
	{
		return self::call($tools . '_read', ['id' => $id])->data->attributes;
	}

	#[DataProvider('clients')]
	public function testAlias(string $tools, string $menu): void
	{
		$url    = ['type' => 'url', 'link' => 'https://www.example.test/'];
		$first  = $this->create($tools, $menu, $url);
		$second = $this->create($tools, $menu, $url);
		$alias  = $this->create($tools, $menu, ['type' => 'alias', 'link' => '', 'params' => ['aliasoptions' => $first, 'menu_text' => 0]]);
		$stored = $this->read($tools, $alias);

		$this->assertSame('alias', $stored->type);
		// This is how Joomla itself stores them.
		$this->assertSame('index.php?Itemid=', $stored->link);
		$this->assertSame($first, (int) $stored->params->aliasoptions);

		self::call($tools . '_update', ['id' => $alias, 'title' => 'Changed ' . self::$unique]);
		$stored = $this->read($tools, $alias);
		$this->assertSame('Changed ' . self::$unique, $stored->title);
		$this->assertSame($first, (int) $stored->params->aliasoptions);

		self::call($tools . '_update', ['id' => $alias, 'params' => json_encode(['aliasoptions' => $second])]);
		$stored = $this->read($tools, $alias);
		$this->assertSame($second, (int) $stored->params->aliasoptions);
		$this->assertSame(0, (int) $stored->params->menu_text);
	}

	#[DataProvider('clients')]
	public function testAliasNeedsATarget(string $tools, string $menu): void
	{
		$this->assertStringContainsString('aliasoptions', self::callExpectingError($tools . '_create', [
			'title' => 'Nowhere ' . self::$unique, 'menutype' => $menu, 'type' => 'alias', 'link' => '',
		]));
	}

	#[DataProvider('clients')]
	public function testUpdateKeepsOptions(string $tools, string $menu): void
	{
		$id = $this->create($tools, $menu, [
			'type' => 'url', 'link' => 'https://www.example.test/', 'params' => ['menu_text' => 0, 'menu-anchor_title' => 'Anchor'],
		]);

		foreach ([['title' => 'Changed ' . self::$unique], ['params' => ['menu-anchor_title' => 'Other']]] as $change)
		{
			self::call($tools . '_update', ['id' => $id] + $change);
			$params = $this->read($tools, $id)->params;
			$this->assertSame(0, (int) $params->menu_text);
			$this->assertSame($change['params']['menu-anchor_title'] ?? 'Anchor', $params->{'menu-anchor_title'});
		}
	}
}
