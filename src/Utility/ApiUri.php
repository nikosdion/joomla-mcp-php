<?php
/**
 * @package       joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license       AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Utility;

use Joomla\Uri\Uri;

/**
 * A URI whose query string is URL-encoded.
 *
 * Joomla's own Uri class decodes the query string it builds. A space or a non-ASCII character then makes the URL invalid,
 * and characters such as `&`, `#`, `+` and `%` change or cut short the value the server receives.
 */
final class ApiUri extends Uri
{
	/** @inheritdoc */
	protected static function buildQuery(array $params)
	{
		// Square brackets are safe as they are, and keep keys such as filter[search] readable in the log.
		return str_replace(
			['%5B', '%5D'],
			['[', ']'],
			http_build_query($params, '', '&', PHP_QUERY_RFC3986)
		);
	}
}
