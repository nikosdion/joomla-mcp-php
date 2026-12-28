<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Utility;

trait JsonInputCompatibilityTrait
{
	/**
	 * Accepts either an associative array or a JSON object string and returns an associative array.
	 *
	 * Null, i.e. an optional argument which was left out, stays null.
	 */
	private function normaliseJsonObjectInput(array|string|null $value, string $fieldName): ?array
	{
		if ($value === null || is_array($value))
		{
			return $value;
		}

		try
		{
			$decoded = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
		}
		catch (\JsonException)
		{
			throw new \RuntimeException(sprintf('The %s value must be a valid JSON object.', $fieldName));
		}

		if (!is_array($decoded))
		{
			throw new \RuntimeException(sprintf('The %s value must be a JSON object.', $fieldName));
		}

		return $decoded;
	}
}
