<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Utility;

use Joomla\Http\Response;

trait HandleJoomlaAPIErrorTrait
{
	public function handlePossibleJoomlaAPIError(Response $response): void
	{
		$statusCode = $response->getStatusCode();

		// We only handle HTTP statuses outside the 2xx range.
		if ($statusCode >= 200 && $statusCode < 300)
		{
			return;
		}

		// Try to parse the response body as JSON.
		$body = (string) $response->getBody();

		try
		{
			$parsedBody = json_decode($body, false, flags: JSON_THROW_ON_ERROR);
		}
		catch (\JsonException $e)
		{
			$parsedBody = null;
		}

		// If we had a Joomla API error, throw a more descriptive exception.
		$errors = is_object($parsedBody) ? ($parsedBody->errors ?? null) : null;
		// When PHP itself fails (an Error, not an Exception), Joomla returns one error instead of a list of them.
		$error = is_array($errors) ? array_shift($errors) : $errors;

		if (is_object($error) && isset($error->title))
		{
			$message = $error->title;

			// In debug mode Joomla also says what happened. The rest of the detail is a stack trace.
			if (is_string($error->detail ?? null))
			{
				$message .= ': ' . strtok($error->detail, "\n");
			}

			throw new \RuntimeException($message, isset($error->code) ? (int) $error->code : $statusCode);
		}

		// Otherwise, throw a generic exception.
		throw new \RuntimeException('Failed to process Joomla API response: ' . $body, $statusCode);
	}
}