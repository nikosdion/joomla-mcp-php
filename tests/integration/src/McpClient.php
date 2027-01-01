<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

use RuntimeException;

/**
 * Starts the MCP server the way an MCP client does, and talks to it over its standard input and output.
 */
final class McpClient
{
	private const TIMEOUT = 60;

	/** @var resource|null */
	private $process;

	/** @var array<int, resource> */
	private array $pipes = [];

	private string $buffer = '';

	private int $lastId = 0;

	private string $stderrFile;

	private string $logFile;

	/** The reply to the initialize request. */
	public readonly object $serverInfo;

	/**
	 * @param   string    $url        The site's address
	 * @param   string    $token      The API token. It never appears in an exception of this class.
	 * @param   string[]  $arguments  More command line options for the server
	 * @param   bool      $log        Give the server a log file? Without one it uses its default log folder.
	 */
	public function __construct(string $url, private readonly string $token, array $arguments = [], bool $log = true)
	{
		$this->stderrFile = tempnam(sys_get_temp_dir(), 'mcp-stderr-');
		$this->logFile    = tempnam(sys_get_temp_dir(), 'mcp-log-');

		$process = proc_open(
			[
				PHP_BINARY, dirname(__DIR__, 3) . '/mcp4joomla.php', 'server',
				...($log ? ['--log=' . $this->logFile] : []), ...$arguments,
			],
			[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $this->stderrFile, 'a']],
			$this->pipes,
			null,
			['JOOMLA_BASE_URL' => $url, 'BEARER_TOKEN' => $token, 'PATH' => (string) getenv('PATH')]
		);

		if (!is_resource($process))
		{
			throw new RuntimeException('Could not start the MCP server.');
		}

		$this->process = $process;
		stream_set_blocking($this->pipes[1], false);

		$this->serverInfo = $this->request('initialize', [
			'protocolVersion' => '2025-03-26',
			'capabilities'    => (object) [],
			'clientInfo'      => ['name' => 'integration-tests', 'version' => '1.0'],
		]);
		$this->send(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
	}

	public function __destruct()
	{
		$this->close();
	}

	public function close(): void
	{
		if ($this->process === null)
		{
			return;
		}

		foreach ($this->pipes as $pipe)
		{
			fclose($pipe);
		}

		proc_terminate($this->process, 9);
		proc_close($this->process);
		$this->process = null;

		foreach ([$this->stderrFile, ...glob($this->logFile . '*')] as $file)
		{
			@unlink($file);
		}
	}

	/**
	 * Returns every tool the server offers, by name.
	 *
	 * @return  array<string, object>
	 */
	public function listTools(): array
	{
		$tools  = [];
		$cursor = null;

		do
		{
			$result = $this->request('tools/list', $cursor === null ? (object) [] : ['cursor' => $cursor]);

			foreach ($result->tools as $tool)
			{
				$tools[$tool->name] = $tool;
			}

			$cursor = $result->nextCursor ?? null;
		} while ($cursor !== null);

		return $tools;
	}

	/**
	 * Calls a tool and returns its reply as the server sent it, whether it succeeded or not.
	 *
	 * @param   array<string, mixed>  $arguments
	 *
	 * @throws  McpError  When the server refuses the call, e.g. because of an invalid argument
	 */
	public function callTool(string $name, array $arguments = []): object
	{
		return $this->request('tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
	}

	/**
	 * What the server wrote to its standard error and log, without the token.
	 */
	public function diagnostics(): string
	{
		$output = '';

		foreach ([$this->stderrFile, ...glob($this->logFile . '*')] as $file)
		{
			$output .= substr((string) @file_get_contents($file), -4000);
		}

		return str_replace($this->token, '[token]', $output);
	}

	private function request(string $method, array|object $parameters): object
	{
		$id = ++$this->lastId;
		$this->send(['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $parameters]);

		do
		{
			$message = $this->receive($method);
		} while (($message->id ?? null) !== $id);

		if (isset($message->error))
		{
			throw new McpError((string) $message->error->message, (int) $message->error->code);
		}

		return $message->result;
	}

	private function send(array $message): void
	{
		$line = json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";

		if (@fwrite($this->pipes[0], $line) !== strlen($line))
		{
			throw new RuntimeException("The MCP server is gone.\n" . $this->diagnostics());
		}
	}

	private function receive(string $method): object
	{
		$deadline = microtime(true) + self::TIMEOUT;

		while (($end = strpos($this->buffer, "\n")) === false)
		{
			$left = $deadline - microtime(true);

			if ($left <= 0)
			{
				throw new RuntimeException(
					sprintf("No reply to %s in %d seconds.\n%s", $method, self::TIMEOUT, $this->diagnostics())
				);
			}

			$read  = [$this->pipes[1]];
			$write = $except = null;
			stream_select($read, $write, $except, (int) ceil(min($left, 1)));

			$this->buffer .= (string) fread($this->pipes[1], 65536);

			if (feof($this->pipes[1]) && !str_contains($this->buffer, "\n"))
			{
				throw new RuntimeException(
					sprintf("The MCP server stopped without replying to %s.\n%s", $method, $this->diagnostics())
				);
			}
		}

		$line         = substr($this->buffer, 0, $end);
		$this->buffer = substr($this->buffer, $end + 1);

		return json_decode($line) ?? throw new RuntimeException(
			'The server printed something other than MCP messages, which MCP clients cannot read: ' . substr($line, 0, 500)
		);
	}
}
