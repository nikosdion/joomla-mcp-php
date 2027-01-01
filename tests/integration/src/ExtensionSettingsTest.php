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
 * Modules, template styles, custom fields, field groups and plugins: the records which have options.
 */
final class ExtensionSettingsTest extends IntegrationTestCase
{
	/** What differs between two reads of the same record, or is of no interest. */
	private const VOLATILE = ['title', 'modified', 'modified_by', 'modified_time', 'checked_out', 'checked_out_time', 'xml'];

	/**
	 * An existing record of each kind: the start of the names of its tools, its name, what its tools need besides its ID,
	 * and one of its options.
	 */
	public static function existingRecords(): array
	{
		$inArticles = ['context' => 'content/articles'];

		return [
			'site module'                  => ['modules_site', 'siteModule.walrus', [], 'params', 'bootstrap_size', ['header_class' => 'abc']],
			'administrator module'         => ['modules_admin', 'adminModule.walrus', [], 'params', 'bootstrap_size', ['header_class' => 'abc']],
			'site template style'          => ['templates_sitestyles', 'siteStyle.walrus', [], 'params', 'siteTitle', ['siteDescription' => 'abc']],
			'administrator template style' => [
				'templates_adminstyles', 'adminStyle.walrus', [], 'params', 'logoBrandLargeAlt', ['logoBrandSmallAlt' => 'abc'],
			],
			'field'                        => ['fields', 'field.walrus', $inArticles, 'params', 'hint', ['prefix' => 'abc']],
			'field, options of its type'   => ['fields', 'field.walrus', $inArticles, 'fieldparams', 'maxlength', ['filter' => 'raw']],
			'field group'                  => ['fields_groups', 'fieldGroup.walrus', $inArticles, 'params', 'display_readonly', []],
		];
	}

	#[DataProvider('existingRecords')]
	public function testAcceptsOptionsInEveryForm(string $tools, string $record, array $arguments, string $argument, string $option, array $other): void
	{
		$arguments['id'] = self::$site->records->$record;

		$this->changeOptions($tools, $arguments, $argument, $option, $other);
	}

	public function testAcceptsOptionsInEveryFormWithoutSchema(): void
	{
		$server    = self::$mcp;
		self::$mcp = self::startServer(['--no-schema']);

		try
		{
			$this->changeOptions('modules_site', ['id' => self::$site->records->{'siteModule.walrus'}], 'params', 'bootstrap_size', ['header_class' => 'abc']);
		}
		finally
		{
			self::$mcp->close();
			self::$mcp = $server;
		}
	}

	private function changeOptions(string $tools, array $arguments, string $argument, string $option, array $other): void
	{
		$expect = function (string $value) use ($tools, $arguments, $argument, $option, $other): void {
			$stored = (array) self::call($tools . '_read', $arguments)->data->attributes->$argument;
			$this->assertEquals([$option => $value] + $other, array_intersect_key($stored, [$option => 0] + $other));
		};

		self::call($tools . '_update', $arguments + [$argument => [$option => '1'] + $other]);
		$expect('1');

		self::call($tools . '_update', $arguments + [$argument => json_encode([$option => '0'])]);
		$expect('0');

		self::call($tools . '_update', $arguments);
		$expect('0');

		self::call($tools . '_update', $arguments + [$argument => (object) []]);
		$expect('0');

		$this->assertStringContainsString(
			'must be a valid JSON object', self::callExpectingError($tools . '_update', $arguments + [$argument => 'nonsense'])
		);
	}

	public static function serverArguments(): array
	{
		return ['normal' => [[]], 'without schema' => [['--no-schema']]];
	}

	/**
	 * @param   string[]  $arguments
	 */
	#[DataProvider('serverArguments')]
	public function testOffersObjectsAndStrings(array $arguments): void
	{
		$server = self::startServer($arguments);
		$tools  = $server->listTools();
		$server->close();
		$checked = 0;

		foreach ($tools as $name => $tool)
		{
			foreach (array_intersect_key((array) $tool->inputSchema->properties, array_flip(['params', 'fieldparams', 'configData'])) as $argument => $schema)
			{
				$types = array_column($schema->anyOf ?? [], 'type');
				$this->assertContains('object', $types, "$name, $argument");
				$this->assertContains('string', $types, "$name, $argument");
				$this->assertSame(!in_array($argument, $tool->inputSchema->required ?? [], true), in_array('null', $types, true), "$name, $argument");
				$checked++;
			}
		}

		$this->assertSame(22, $checked);
	}

	public function testPlugin(): void
	{
		$id     = (int) self::call('plugins_list', ['filterFolder' => 'system', 'filterElement' => 'debug'])->data[0]->id;
		$before = self::call('plugins_read', ['id' => $id])->data->attributes;
		$this->afterwards('plugins_update', [
			'id' => $id, 'enabled' => $before->enabled, 'access' => $before->access, 'ordering' => $before->ordering,
		]);

		self::call('plugins_update', ['id' => $id, 'access' => 3]);
		$after = self::call('plugins_read', ['id' => $id])->data->attributes;
		$this->assertSame(3, (int) $after->access);
		$this->assertEquals(self::comparable($before, ['access']), self::comparable($after, ['access']));
	}

	public static function moduleTools(): array
	{
		return ['site' => ['modules_site', 'siteModule.walrus'], 'administrator' => ['modules_admin', 'adminModule.walrus']];
	}

	#[DataProvider('moduleTools')]
	public function testModulePosition(string $tools, string $record): void
	{
		$id     = self::$site->records->$record;
		$stored = static fn(): string => self::call($tools . '_read', ['id' => $id])->data->attributes->position;
		$before = $stored();
		$this->afterwards($tools . '_update', ['id' => $id, 'position' => $before]);

		self::call($tools . '_update', ['id' => $id, 'position' => 'sidebar-right']);
		$this->assertSame('sidebar-right', $stored());

		self::call($tools . '_update', ['id' => $id, 'note' => 'Unrelated']);
		$this->assertSame('sidebar-right', $stored());
	}

	/**
	 * Each kind of record we can create: the start of the names of its tools, the required arguments, what else must be
	 * stored when nothing else is given, and options to set.
	 */
	public static function newRecords(): array
	{
		$module = ['position' => '', 'published' => 1, 'access' => 1, 'showtitle' => 1, 'language' => '*', 'assignment' => 0];
		$options = ['module_tag' => 'div', 'bootstrap_size' => '0', 'header_tag' => 'h3', 'header_class' => '', 'style' => '0'];
		$field  = [
			'type'  => 'text', 'description' => '', 'default_value' => '', 'state' => 1, 'access' => 1, 'language' => '*', 'group_id' => 0,
			'required' => 0, 'assigned_cat_ids' => [0],
		];
		$fieldOptions = ['showlabel' => '1', 'display' => '2', 'display_readonly' => '2', 'searchindex' => '0'];

		$kinds = [
			'site module'                  => ['modules_site', ['module' => 'mod_custom'], $module + ['client_id' => 0], $options, ['header_class' => 'abc']],
			'administrator module'         => ['modules_admin', ['module' => 'mod_custom'], $module + ['client_id' => 1], $options, ['header_class' => 'abc']],
			'site template style'          => ['templates_sitestyles', ['template' => 'cassiopeia'], ['home' => '0', 'client_id' => 0], ['brand' => '1', 'colorName' => 'colors_standard'], ['siteTitle' => 'abc']],
			'administrator template style' => ['templates_adminstyles', ['template' => 'atum'], ['home' => '0', 'client_id' => 1], ['hue' => 'hsl(214, 63%, 20%)', 'monochrome' => '0'], ['logoBrandLargeAlt' => 'abc']],
			'field'                        => ['fields', ['context' => 'content/articles', 'type' => 'text'], $field + ['context' => 'com_content.article'], $fieldOptions, ['hint' => 'abc']],
		];

		foreach ([
			'content/articles' => 'com_content.article', 'content/categories' => 'com_content.categories', 'contacts/contact' => 'com_contact.contact',
			'contacts/mail' => 'com_contact.mail', 'contacts/categories' => 'com_contact.categories', 'users' => 'com_users.user',
		] as $context => $stored)
		{
			$kinds['field group of ' . $context] = [
				'fields_groups', ['context' => $context], ['context' => $stored, 'description' => '', 'state' => 1, 'access' => 1, 'language' => '*'],
				['display_readonly' => '1'], ['display_readonly' => '0'],
			];
			$kinds['field of ' . $context] = ['fields', ['context' => $context, 'type' => 'text'], ['context' => $stored], [], ['hint' => 'abc']];
		}

		return $kinds;
	}

	#[DataProvider('newRecords')]
	public function testLifecycle(string $tools, array $required, array $defaults, array $defaultOptions, array $options): void
	{
		foreach (['left out' => null, 'object' => $options, 'string' => json_encode($options), 'empty object' => (object) []] as $form => $params)
		{
			$title     = 'Lifecycle ' . $form . ' ' . self::$unique;
			$record    = self::call($tools . '_create', ['title' => $title] + $required + ($params === null ? [] : ['params' => $params]))->data;
			$arguments = array_intersect_key($required, ['context' => null]) + ['id' => (int) $record->id];
			$read      = static fn(): object => self::call($tools . '_read', $arguments)->data->attributes;
			$this->afterwards($tools . '_delete', $arguments);

			$created = $read();
			$this->assertSame($title, $created->title);

			foreach ($defaults as $name => $value)
			{
				$this->assertEquals($value, $created->$name, "$form, $name");
			}

			foreach (is_string($params) || is_array($params) ? $options : $defaultOptions as $name => $value)
			{
				$this->assertSame($value, (string) ($created->params->$name ?? '(none)'), "$form, option $name");
			}

			if (isset($created->home))
			{
				self::call($tools . '_update', $arguments + ['home' => false]);
				$this->assertSame('0', $read()->home);
			}

			self::call($tools . '_update', $arguments + ['title' => $title . ' changed']);
			$changed = $read();
			$this->assertSame($title . ' changed', $changed->title);
			$this->assertEquals(self::comparable($created), self::comparable($changed), $form);

			// Joomla only deletes fields and field groups which are in the trash. Joomla 5 does not say that it did not.
			$this->assertTrue(self::call($tools . '_delete', $arguments));
			self::callExpectingError($tools . '_read', $arguments);
		}
	}

	#[DataProvider('moduleTools')]
	public function testCreateModuleInPosition(string $tools): void
	{
		$module = self::call($tools . '_create', [
			'title' => 'In a position ' . self::$unique, 'module' => 'mod_menu', 'position' => 'sidebar-right',
		])->data;
		$this->afterwards($tools . '_delete', ['id' => (int) $module->id]);
		$this->assertSame('sidebar-right', $module->attributes->position);
	}

	#[DataProvider('moduleTools')]
	public function testUpdateKeepsMenuAssignment(string $tools, string $record): void
	{
		$id   = self::$site->records->$record;
		$uri  = 'modules/' . ($tools === 'modules_site' ? 'site' : 'administrator') . '/' . $id;
		$item = (int) self::call('menus_siteitems_list', ['pageLimit' => 1])->data[0]->id;

		foreach ([['1', [$item]], ['-1', [$item]], ['-', []], ['0', [0]]] as [$assignment, $assigned])
		{
			self::patch($uri, ['assignment' => $assignment, 'assigned' => $assigned, 'params' => ['layout' => '_:default']]);
			$before = self::call($tools . '_read', ['id' => $id])->data->attributes;
			$this->assertSame($assignment, (string) $before->assignment);

			self::call($tools . '_update', ['id' => $id, 'note' => 'With ' . $assignment]);
			$after = self::call($tools . '_read', ['id' => $id])->data->attributes;
			$this->assertSame('With ' . $assignment, $after->note);
			$this->assertEquals($before->assignment, $after->assignment);
			$this->assertEquals($before->assigned, $after->assigned);

			// Joomla only accepts the state together with the options.
			self::call($tools . '_trash', ['id' => $id]);
			$after = self::call($tools . '_read', ['id' => $id])->data->attributes;
			$this->assertSame(-2, (int) $after->published);
			$this->assertEquals($before->assigned, $after->assigned);
			self::call($tools . '_update', ['id' => $id, 'published' => 1]);
		}
	}

	#[DataProvider('moduleTools')]
	public function testModuleOnMenuItems(string $tools): void
	{
		[$menuItems, $menu] = $tools === 'modules_site' ? ['menus_siteitems', 'mainmenu'] : ['menus_adminitems', 'admin-walrus'];
		$items = [];

		foreach (['One', 'Two'] as $name)
		{
			$items[] = $id = (int) self::call($menuItems . '_create', [
				'title' => "$name " . self::$unique, 'menutype' => $menu, 'type' => 'url', 'link' => 'https://www.example.test/',
			])->data->id;
			$this->afterwards($menuItems . '_delete', ['id' => $id]);
		}

		$module = ['title' => 'On menu items ' . self::$unique, 'module' => 'mod_custom'];
		$id     = (int) self::call($tools . '_create', $module + ['assigned' => $items])->data->id;
		$this->afterwards($tools . '_delete', ['id' => $id]);
		$expect = function (string $assignment, array $assigned) use ($tools, $id): void {
			$stored = self::call($tools . '_read', ['id' => $id])->data->attributes;
			$this->assertSame($assignment, (string) $stored->assignment);
			$this->assertEqualsCanonicalizing($assigned, array_map('intval', $stored->assigned));
		};
		$update = static fn(array $change): mixed => self::call($tools . '_update', ['id' => $id] + $change);

		// Choosing menu items is enough to show the module only on them.
		$expect('1', $items);
		$update(['assigned' => [$items[0]]]);
		$expect('1', [$items[0]]);
		$update(['assignment' => '-1']);
		$expect('-1', [-$items[0]]);
		$update(['assigned' => $items]);
		$expect('-1', [-$items[0], -$items[1]]);
		$update(['assignment' => '0']);
		$expect('0', [0]);
		$update(['assigned' => [$items[1]]]);
		$expect('1', [$items[1]]);
		$update(['assignment' => '-']);
		$expect('-', []);

		foreach (['0', '-'] as $assignment)
		{
			$contradiction = ['assignment' => $assignment, 'assigned' => $items];
			$this->assertStringContainsString(
				'assigned', self::callExpectingError($tools . '_update', ['id' => $id] + $contradiction)
			);
			self::callExpectingError($tools . '_create', $module + $contradiction);
		}

		// Joomla would show such a module nowhere, and everywhere.
		foreach (['1', '-1'] as $assignment)
		{
			$this->assertStringContainsString(
				'assigned', self::callExpectingError($tools . '_update', ['id' => $id, 'assignment' => $assignment])
			);
			self::callExpectingError($tools . '_create', $module + ['assignment' => $assignment]);
		}

		$expect('-', []);
	}

	public function testUpdateKeepsMenuItemsOfSiteStyle(): void
	{
		$style = (int) self::call('templates_sitestyles_create', ['title' => 'Used ' . self::$unique, 'template' => 'cassiopeia'])->data->id;
		$this->afterwards('templates_sitestyles_delete', ['id' => $style]);
		$items = [];

		// More than Joomla returns in one page.
		foreach (range(1, 25) as $i)
		{
			$items[] = $id = (int) self::call('menus_siteitems_create', [
				'title' => "Styled $i " . self::$unique, 'menutype' => 'mainmenu', 'type' => 'url', 'link' => 'https://www.example.test/',
				'published' => $i % 2,
			])->data->id;
			$this->afterwards('menus_siteitems_delete', ['id' => $id]);
		}

		self::patch('templates/styles/site/' . $style, ['assigned' => $items]);
		$styles = static fn(): array => array_unique(array_map(
			static fn(int $id): int => (int) self::call('menus_siteitems_read', ['id' => $id])->data->attributes->template_style_id, $items
		));
		$this->assertSame([$style], $styles());

		self::call('templates_sitestyles_update', ['id' => $style, 'title' => 'Used and changed ' . self::$unique]);
		$this->assertSame([$style], $styles());
		$this->assertSame(
			'Used and changed ' . self::$unique, self::call('templates_sitestyles_read', ['id' => $style])->data->attributes->title
		);
	}

	/**
	 * Joomla's API cannot change a plugin with required options. It complains about options we cannot send.
	 */
	public function testExplainsPluginsWithRequiredOptions(): void
	{
		$plugin = self::call('plugins_list', ['filterFolder' => 'content', 'filterElement' => 'joomla'])->data[0];
		$error  = self::callExpectingError('plugins_update', ['id' => (int) $plugin->id, 'ordering' => 5]);

		$this->assertStringContainsString('Nothing was changed', $error);
		$this->assertStringContainsString('required options', $error);
		$this->assertSame(
			$plugin->attributes->ordering, self::call('plugins_read', ['id' => (int) $plugin->id])->data->attributes->ordering
		);
	}

	public function testUpdateKeepsCategoriesOfField(): void
	{
		$id = self::$site->records->{'field.walrus'};
		self::patch('fields/content/articles/' . $id, ['assigned_cat_ids' => [2]]);

		$arguments = ['context' => 'content/articles', 'id' => $id];
		self::call('fields_update', $arguments + ['label' => 'Changed']);
		$this->assertEquals([2], self::call('fields_read', $arguments)->data->attributes->assigned_cat_ids);
	}

	private static function comparable(object $attributes, array $except = []): array
	{
		return array_diff_key((array) $attributes, array_flip([...self::VOLATILE, ...$except]));
	}
}
