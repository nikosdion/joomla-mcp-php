<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Utility;

trait DeleteThroughTrashTrait
{
	/**
	 * Deletes a record, after moving it to the trash if Joomla does not delete it otherwise.
	 *
	 * @param   HttpDecorator  $http   The HTTP client.
	 * @param   string         $uri    API endpoint URI of the record.
	 * @param   callable       $trash  Moves the record to the trash.
	 *
	 * @return  bool  Always true.
	 * @throws  \RuntimeException  When the record is still there.
	 */
	private function deleteThroughTrash(HttpDecorator $http, string $uri, callable $trash): bool
	{
		if ($this->deleteAndCheck($http, $uri))
		{
			return true;
		}

		$trash();

		if ($this->deleteAndCheck($http, $uri))
		{
			return true;
		}

		throw new \RuntimeException('Joomla did not delete it, and did not say why. It is now in the trash.');
	}

	private function deleteAndCheck(HttpDecorator $http, string $uri): bool
	{
		$response = $http->delete($uri);

		// Joomla 6 answers this when the record is not in the trash. Joomla 5 answers that it has deleted it, but it has not.
		if ($response->getStatusCode() === 409)
		{
			return false;
		}

		$this->handlePossibleJoomlaAPIError($response);

		$response = $http->get($uri);

		if ($response->getStatusCode() === 404)
		{
			return true;
		}

		$this->handlePossibleJoomlaAPIError($response);

		return false;
	}
}
