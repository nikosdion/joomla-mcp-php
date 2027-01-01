<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

/**
 * The HTTP status code of redirects.
 */
final class RedirectsTest extends IntegrationTestCase
{
	public function testStatusCode(): void
	{
		$old    = self::$site->url . '/index.php/gone-' . self::$unique;
		$id     = (int) self::call('redirects_create', ['oldUrl' => $old, 'newUrl' => self::$site->url . '/', 'statusCode' => 302])->data->id;
		$this->afterwards('redirects_delete', ['id' => $id]);
		$stored = static fn(): int => (int) self::call('redirects_read', ['id' => $id])->data->attributes->header;
		$this->assertSame(302, $stored());

		foreach ([303, 307, 308, 301] as $code)
		{
			self::call('redirects_update', ['id' => $id, 'statusCode' => $code]);
			$this->assertSame($code, $stored());
		}

		self::call('redirects_update', ['id' => $id, 'statusCode' => 307]);
		self::call('redirects_update', ['id' => $id, 'comment' => 'Unrelated']);
		$this->assertSame(307, $stored());

		$plugin = self::call('plugins_list', ['filterFolder' => 'system', 'filterElement' => 'redirect'])->data[0];
		$this->afterwards('plugins_update', ['id' => (int) $plugin->id, 'enabled' => $plugin->attributes->enabled]);
		self::call('plugins_update', ['id' => (int) $plugin->id, 'enabled' => 1]);
		$this->afterwards('config_component_update', ['componentName' => 'com_redirect', 'configData' => ['mode' => 0]]);

		// What our tools say about the Advanced Mode of Joomla's redirects.
		foreach ([1 => 307, 0 => 301] as $mode => $code)
		{
			self::patch('config/com_redirect', ['mode' => $mode]);
			$context = stream_context_create(['http' => ['follow_location' => 0, 'ignore_errors' => true]]);
			$this->assertStringContainsString(" $code ", get_headers($old, false, $context)[0], "Advanced Mode $mode");
			$this->assertSame($code, $stored(), "Advanced Mode $mode");
		}
	}
}
