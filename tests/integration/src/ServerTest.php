<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

/**
 * The server itself: the MCP handshake, which tools it offers, and how it reports errors.
 */
final class ServerTest extends IntegrationTestCase
{
	public function testHandshake(): void
	{
		$this->assertNotEmpty(self::$mcp->serverInfo->serverInfo->name);
		$this->assertObjectHasProperty('tools', self::$mcp->serverInfo->capabilities);
	}

	public function testOffersTheToolsWhichListToolsPrints(): void
	{
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 3) . '/mcp4joomla.php') . ' list-tools', $output);

		$expected = array_map('trim', array_filter($output, static fn(string $line): bool => str_starts_with($line, '  ')));
		$actual   = array_keys(self::$mcp->listTools());

		$this->assertGreaterThan(200, count($actual));
		$this->assertEqualsCanonicalizing($expected, $actual);
	}

	public function testCategoriesOption(): void
	{
		$server = self::startServer(['--categories=Tags,Users']);
		$tools  = array_keys($server->listTools());
		$server->close();

		$this->assertContains('tags_list', $tools);
		$this->assertContains('users_groups_list', $tools);
		// User code (user_…) is not in a category of ours.
		$this->assertSame([], preg_grep('/^(tags|users|user)_/', $tools, PREG_GREP_INVERT));
	}

	public function testNoAtsOption(): void
	{
		$server = self::startServer(['--no-ats']);
		$tools  = array_keys($server->listTools());
		$server->close();

		$this->assertContains('tags_list', $tools);
		$this->assertSame([], preg_grep('/^tickets_/', $tools));
	}

	public function testNoPaddleOption(): void
	{
		// The Paddle tools need no com_paddle until they are used.
		$offered = static function (string ...$options): array {
			$server = self::startServer($options);
			$tools  = array_keys($server->listTools());
			$server->close();

			return $tools;
		};

		$this->assertContains('paddle_products_list', $offered('--categories=Paddle'));

		$tools = $offered('--no-paddle');
		$this->assertContains('tags_list', $tools);
		$this->assertContains('tickets_tickets_list', $tools);
		$this->assertSame([], preg_grep('/^paddle_/', $tools));

		$tools = $offered('--no-paddle', '--no-ats');
		$this->assertContains('tags_list', $tools);
		$this->assertSame([], preg_grep('/^(paddle|tickets)_/', $tools));

		foreach (['--categories=Tags,Paddle', '--tools=tags_list,paddle_products_list'] as $option)
		{
			$tools = $offered('--no-paddle', $option);
			$this->assertContains('tags_list', $tools);
			$this->assertSame([], preg_grep('/^paddle_/', $tools), $option);
		}
	}

	public function testNonDestructiveOption(): void
	{
		$server = self::startServer(['--non-destructive']);
		$tools  = array_keys($server->listTools());
		$server->close();

		$this->assertContains('content_articles_list', $tools);
		$this->assertContains('content_articles_read', $tools);
		$this->assertSame([], preg_grep('/_(create|update|trash|delete)$/', $tools));
	}

	public function testDevNullTurnsOffLogging(): void
	{
		// The last --log is the one which counts.
		$server = self::startServer(['--log=/dev/null', '--debug']);
		$reply  = $server->callTool('tags_list');
		$server->close();

		$this->assertFalse($reply->isError ?? false, $reply->content[0]->text ?? '');
		// A log file which rotates has the date in its name.
		$this->assertSame([], glob('/dev/null?*'));
	}

	public function testWorksWithoutALogFolder(): void
	{
		// The server cannot make its default log folder: this repository is read-only here.
		$this->assertDirectoryDoesNotExist(dirname(__DIR__, 3) . '/log');

		$server = new McpClient(self::$site->url, self::$site->token, log: false);
		$reply  = $server->callTool('tags_list');
		$server->close();

		$this->assertFalse($reply->isError ?? false, $reply->content[0]->text ?? '');
		$this->assertSame([], glob('/dev/null?*'));
	}

	public function testInvalidArgumentIsRefused(): void
	{
		$this->expectException(McpError::class);
		$this->expectExceptionMessageMatches('/invalid/i');

		self::$mcp->callTool('content_articles_read', ['id' => 'not a number']);
	}

	public function testErrorOfJoomlaIsReported(): void
	{
		$error = self::callExpectingError('content_articles_read', ['id' => 99999999]);

		$this->assertStringContainsStringIgnoringCase('not', $error);
	}
}
