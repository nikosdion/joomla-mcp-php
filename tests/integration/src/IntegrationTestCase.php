<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests which use the real MCP server against the throwaway site of docker/run.sh.
 *
 * Every test class starts one server. A missing or broken site is a failure, never a skipped test.
 */
abstract class IntegrationTestCase extends TestCase
{
	/** What docker/run.sh provisioned. */
	protected static object $site;

	protected static McpClient $mcp;

	/** Added to names and aliases, so that tests can run again on a site which was kept. */
	protected static string $unique;

	/** @var array<int, array{string, array<string, mixed>}> Calls which remove what the test made */
	private array $cleanUp = [];

	public static function setUpBeforeClass(): void
	{
		self::$unique = bin2hex(random_bytes(3));
		self::$mcp    = self::startServer();
	}

	public static function tearDownAfterClass(): void
	{
		self::$mcp->close();
	}

	protected function tearDown(): void
	{
		foreach (array_reverse($this->cleanUp) as [$tool, $arguments])
		{
			// The test may have removed the record already.
			self::$mcp->callTool($tool, $arguments);
		}

		$this->cleanUp = [];
	}

	/**
	 * @param   string[]  $arguments  More command line options for the server
	 */
	protected static function startServer(array $arguments = []): McpClient
	{
		$file = dirname(__DIR__) . '/provisioned.json';

		if (!is_file($file))
		{
			throw new RuntimeException('There is no test site. Run tests/integration/docker/run.sh.');
		}

		self::$site = json_decode((string) file_get_contents($file), false, flags: JSON_THROW_ON_ERROR);

		return new McpClient(self::$site->url, self::$site->token, $arguments);
	}

	/**
	 * Calls a tool which must succeed, and returns what it returned.
	 *
	 * @param   array<string, mixed>  $arguments
	 */
	protected static function call(string $tool, array $arguments = []): mixed
	{
		$reply = self::$mcp->callTool($tool, $arguments);
		$text  = $reply->content[0]->text ?? '';

		if ($reply->isError ?? false)
		{
			throw new RuntimeException(
				sprintf('%s(%s) failed: %s', $tool, json_encode($arguments, JSON_UNESCAPED_UNICODE), $text)
			);
		}

		return json_decode($text, false, flags: JSON_THROW_ON_ERROR);
	}

	/**
	 * Calls a tool which must fail, and returns its error message.
	 *
	 * @param   array<string, mixed>  $arguments
	 */
	protected static function callExpectingError(string $tool, array $arguments = []): string
	{
		$reply = self::$mcp->callTool($tool, $arguments);

		self::assertTrue($reply->isError ?? false, $tool . ' was expected to fail, but it did not.');

		return $reply->content[0]->text;
	}

	/**
	 * Calls a list tool, and returns the IDs in its result, in order.
	 *
	 * @param   array<string, mixed>  $arguments
	 *
	 * @return  string[]
	 */
	protected static function listIds(string $tool, array $arguments = []): array
	{
		return array_map(
			static fn(object $item): string => (string) $item->id,
			self::call($tool, $arguments + ['pageLimit' => 1000])->data
		);
	}

	/**
	 * Calls a tool after the test, whatever its outcome.
	 *
	 * @param   array<string, mixed>  $arguments
	 */
	protected function afterwards(string $tool, array $arguments): void
	{
		$this->cleanUp[] = [$tool, $arguments];
	}

	/**
	 * Changes a record through Joomla's API, without our tools.
	 */
	protected static function patch(string $uri, array $data): void
	{
		$reply = file_get_contents(self::$site->url . '/api/index.php/v1/' . $uri, false, stream_context_create(['http' => [
			'method'  => 'PATCH',
			'header'  => ['Content-Type: application/json', 'Accept: application/vnd.api+json', 'X-Joomla-Token: ' . self::$site->token],
			'content' => json_encode($data),
		]]));

		if ($reply === false)
		{
			throw new RuntimeException('Joomla refused to change ' . $uri);
		}
	}
}
