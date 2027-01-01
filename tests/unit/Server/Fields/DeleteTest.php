<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Unit\Server\Fields;

use Dionysopoulos\Mcp4Joomla\Server\Fields\FieldGroups;
use Dionysopoulos\Mcp4Joomla\Server\Fields\Fields;
use Dionysopoulos\Mcp4Joomla\Tests\Unit\Stubs\TestContainerTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Joomla only deletes fields and field groups which are in the trash. Joomla 6 says so; Joomla 5 claims to have deleted them.
 */
class DeleteTest extends TestCase
{
	use TestContainerTrait;

	protected function setUp(): void
	{
		$this->setUpTestContainer();
	}

	protected function tearDown(): void
	{
		$this->tearDownTestContainer();
	}

	/** @var string[] The requests which change something, in order */
	private array $requests = [];

	private function delete(string $kind): bool
	{
		return $kind === 'fields' ? (new Fields())->deleteField('users', 7) : (new FieldGroups())->deleteFieldGroup('users', 7);
	}

	/**
	 * Pretends to be Joomla.
	 *
	 * @param   string  $kind     fields or groups
	 * @param   int     $state    The state of the record
	 * @param   int     $refusal  What Joomla answers when it does not delete a record
	 * @param   bool    $ever     Does it delete records in the trash?
	 */
	private function joomla(string $kind, int $state, int $refusal, bool $ever = true): void
	{
		$exists = true;
		$error  = static fn(int $code) => createJoomlaResponse($code, json_encode(['errors' => [['title' => "Error $code", 'code' => $code]]]));
		$record = static function () use ($kind, &$state) {
			return createJoomlaResponse(200, json_encode(['data' => ['type' => $kind, 'id' => '7', 'attributes' => ['state' => $state]]]));
		};

		$this->mockHttp->method('get')->willReturnCallback(function () use (&$exists, $error, $record) {
			return $exists ? $record() : $error(404);
		});
		$this->mockHttp->method('patch')->willReturnCallback(function (string $url, string $data) use (&$state, $record) {
			$state            = json_decode($data, true)['state'];
			$this->requests[] = "state $state";

			return $record();
		});
		$this->mockHttp->method('delete')->willReturnCallback(function () use (&$exists, &$state, $refusal, $ever, $error) {
			$this->requests[] = 'delete';

			if ($state === -2 && $ever)
			{
				$exists = false;
			}

			return !$exists || $refusal === 204 ? createJoomlaResponse(204, '') : $error($refusal);
		});
	}

	public static function versions(): array
	{
		return ['field, Joomla 5' => ['fields', 204], 'field, Joomla 6' => ['fields', 409], 'group, Joomla 5' => ['groups', 204], 'group, Joomla 6' => ['groups', 409]];
	}

	#[DataProvider('versions')]
	public function testTrashesOnlyWhenNeeded(string $kind, int $refusal): void
	{
		$this->joomla($kind, 1, $refusal);
		$this->assertTrue($this->delete($kind));
		$this->assertSame(['delete', 'state -2', 'delete'], $this->requests);
	}

	#[DataProvider('versions')]
	public function testDeletesFromTheTrash(string $kind, int $refusal): void
	{
		$this->joomla($kind, -2, $refusal);
		$this->assertTrue($this->delete($kind));
		$this->assertSame(['delete'], $this->requests);
	}

	#[DataProvider('versions')]
	public function testReportsWhenNothingHelps(string $kind, int $refusal): void
	{
		$this->joomla($kind, 1, $refusal, false);

		try
		{
			$this->delete($kind);
			$this->fail('It claims to have deleted it.');
		}
		catch (RuntimeException $e)
		{
			$this->assertStringContainsString('in the trash', $e->getMessage());
		}

		$this->assertSame(['delete', 'state -2', 'delete'], $this->requests);
	}

	#[DataProvider('versions')]
	public function testDoesNotTrashWhenItMayNotDelete(string $kind): void
	{
		$this->joomla($kind, 1, 403);

		try
		{
			$this->delete($kind);
			$this->fail('It claims to have deleted it.');
		}
		catch (RuntimeException $e)
		{
			$this->assertSame(403, $e->getCode());
		}

		$this->assertSame(['delete'], $this->requests);
	}
}
