<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026 Nicholas K. Dionysopoulos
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

		$this->assertSame(16, $checked);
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

	private static function comparable(object $attributes, array $except = []): array
	{
		return array_diff_key((array) $attributes, array_flip([...self::VOLATILE, ...$except]));
	}
}
