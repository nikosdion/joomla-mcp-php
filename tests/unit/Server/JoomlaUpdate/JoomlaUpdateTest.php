<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Unit\Server\JoomlaUpdate;

use Dionysopoulos\Mcp4Joomla\Server\JoomlaUpdate\JoomlaUpdate;
use Dionysopoulos\Mcp4Joomla\Tests\Unit\Stubs\TestContainerTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class JoomlaUpdateTest extends TestCase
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

	/** @var array<int, array{string, mixed}> The POST requests: the end of the URL, and the data */
	private array $posts = [];

	private static function reply(array $attributes, string $type = 'updates')
	{
		return createJoomlaResponse(200, json_encode(['data' => ['type' => $type, 'id' => 'x', 'attributes' => $attributes]]));
	}

	/**
	 * Pretends to be a site with Joomla 6.2.1 and an update to 6.2.2.
	 *
	 * @param   array   $extract    What extract.php answers, in order
	 * @param   array   $finalized  The result of the last step
	 * @param   string  $token      The update token in the options of Joomla Update
	 */
	private function site(array $extract = [], array $finalized = ['success' => true, 'errors' => []], string $token = 'the-token'): void
	{
		$this->mockHttp->method('get')->willReturnCallback(function (string $url, array $headers) use ($token) {
			if (str_contains($url, 'v1/config/com_joomlaupdate'))
			{
				return createJoomlaResponse(200, json_encode(['data' => array_map(
					static fn(array $option): array => ['type' => 'component', 'id' => '1', 'attributes' => $option],
					[['updatesource' => 'default'], ['update_token' => $token]]
				)]));
			}

			$this->assertSame($token, $headers['X-JUpdate-Token']);

			return str_ends_with($url, 'healthcheck')
				? self::reply(['cms_version' => '6.2.1'], 'healthcheck') : self::reply(['availableUpdate' => '6.2.2']);
		});
		$this->mockHttp->method('post')->willReturnCallback(function (string $url, string $data, array $headers) use (&$extract, $finalized) {
			if ($url === 'https://example.com/administrator/components/com_joomlaupdate/extract.php')
			{
				parse_str($data, $data);
				$this->posts[] = ['extract', $data];

				return createJoomlaResponse(200, $data['task'] === 'finalizeUpdate' ? '{"status":true,"message":null}' : array_shift($extract));
			}

			$this->assertSame('the-token', $headers['X-JUpdate-Token']);
			$this->posts[] = [basename($url), json_decode($data, true)];

			return match (basename($url))
			{
				'prepareUpdate'  => self::reply(['password' => 'the-password', 'filesize' => 5, 'filename' => 'update.zip']),
				'finalizeUpdate' => self::reply($finalized),
				default          => self::reply(['success' => true], 'notification'),
			};
		});
	}

	public function testInstalls(): void
	{
		$this->site(['{"status":true,"done":false,"instance":"abc+/="}', '{"status":true,"done":true,"files":3}']);

		$result = (new JoomlaUpdate())->install('6.2.2');

		$this->assertSame(['fromVersion' => '6.2.1', 'toVersion' => '6.2.2'], $result);
		$this->assertSame([
			['prepareUpdate', ['targetVersion' => '6.2.2']],
			['extract', ['task' => 'startExtract', 'password' => 'the-password']],
			['extract', ['task' => 'stepExtract', 'password' => 'the-password', 'instance' => 'abc+/=']],
			['extract', ['task' => 'finalizeUpdate', 'password' => 'the-password']],
			['finalizeUpdate', ['fromVersion' => '6.2.1', 'updateFileName' => 'update.zip']],
		], $this->posts);
	}

	public function testNotifies(): void
	{
		$this->site(['{"status":true,"done":true}']);
		(new JoomlaUpdate())->install('6.2.2', true);

		$this->assertSame(['notificationSuccess', ['fromVersion' => '6.2.1', 'toVersion' => '6.2.2']], end($this->posts));
	}

	public function testRefusesAnotherVersion(): void
	{
		$this->site();

		try
		{
			(new JoomlaUpdate())->install('6.3.0');
			$this->fail('It installs a version Joomla does not offer.');
		}
		catch (RuntimeException $e)
		{
			$this->assertStringContainsString('6.2.2', $e->getMessage());
		}

		$this->assertSame([], $this->posts);
	}

	private function failure(bool $notify = false): string
	{
		try
		{
			(new JoomlaUpdate())->install('6.2.2', $notify);
		}
		catch (RuntimeException $e)
		{
			$this->assertStringNotContainsString('the-password', $e->getMessage());
			$this->assertStringNotContainsString('the-token', $e->getMessage());

			return $e->getMessage();
		}

		$this->fail('It claims to have installed the update.');
	}

	public function testReportsFailedExtraction(): void
	{
		$this->site(['{"status":true,"done":false,"instance":"a"}', '{"status":false,"done":true,"message":"Could not write x.php"}']);
		$error = $this->failure(true);

		$this->assertStringContainsString('Could not write x.php', $error);
		$this->assertStringContainsString('some files', $error);
		$this->assertSame('notificationFailed', end($this->posts)[0]);
	}

	public function testReportsWhenExtractionIsBlocked(): void
	{
		$this->site(['<html>Forbidden the-password</html>']);

		$this->assertStringContainsString('extract.php', $this->failure());
	}

	public function testReportsFailedDatabaseUpdate(): void
	{
		$this->site(['{"status":true,"done":true}'], ['success' => false, 'errors' => ['Table x']]);

		$this->assertStringContainsString('Table x', $this->failure());
	}

	public function testExplainsAMissingToken(): void
	{
		$this->site(token: '');

		$this->assertStringContainsString('Automated Updates', $this->failure());
	}
}
