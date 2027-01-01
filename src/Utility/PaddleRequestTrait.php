<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Utility;

use Dionysopoulos\Mcp4Joomla\Container\Factory;
use Joomla\Http\Response;

/**
 * Requests to the API of Paddle Integration (com_paddle), the component which sells subscriptions on Akeeba's own site.
 *
 * An argument which is null was left out by the caller, and is never sent.
 */
trait PaddleRequestTrait
{
	use HandleJoomlaAPIErrorTrait;
	use GetDataFromResponseTrait;

	/**
	 * Reads a record or a list.
	 *
	 * @param   string  $path   What comes after v1/paddle/ in the address.
	 * @param   string  $type   The type of the records in the reply.
	 * @param   array   $query  The query string parameters.
	 *
	 * @return  mixed
	 */
	private function paddleGet(string $path, string $type, array $query = []): mixed
	{
		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/paddle/' . $path);

		foreach ($query as $key => $value)
		{
			if ($value !== null)
			{
				$uri->setVar($key, $value);
			}
		}

		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->paddleData($response, $type);
	}

	/**
	 * Reads a list which can be filtered, sorted and read in pages.
	 *
	 * @param   string       $path            What comes after v1/paddle/ in the address.
	 * @param   array        $filters         Query string parameters. com_paddle does not put them in filter[…].
	 * @param   string|null  $orderBy         The column to sort by.
	 * @param   string|null  $orderDirection  ASC or DESC.
	 * @param   int|null     $pageLimit       The most records to return.
	 * @param   int|null     $pageOffset      How many records to skip.
	 *
	 * @return  mixed
	 */
	private function paddleList(
		string $path, array $filters, ?string $orderBy, ?string $orderDirection, ?int $pageLimit, ?int $pageOffset
	): mixed
	{
		return $this->paddleGet($path, $path, $filters + [
			'list[ordering]'  => $orderBy,
			'list[direction]' => $orderDirection === null ? null : strtolower($orderDirection),
			'page[limit]'     => $pageLimit,
			'page[offset]'    => $pageOffset,
		]);
	}

	/**
	 * Creates or changes a record, or makes com_paddle do something with it.
	 *
	 * @param   string  $method  The HTTP method: post or patch.
	 * @param   string  $path    What comes after v1/paddle/ in the address.
	 * @param   string  $type    The type of the record in the reply.
	 * @param   array   $data    The request's body.
	 *
	 * @return  mixed
	 */
	private function paddleSend(string $method, string $path, string $type, array $data = []): mixed
	{
		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/paddle/' . $path);
		$body     = json_encode((object) array_filter($data, static fn($v) => $v !== null), JSON_THROW_ON_ERROR);
		$response = $http->{$method}($uri->toString(), $body, ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->paddleData($response, $type);
	}

	/**
	 * Gets the data out of a reply. Errors do not quote the reply: that of a product has its Paddle secret.
	 *
	 * @param   Response  $response  The reply.
	 * @param   string    $type      The type of the records in the reply.
	 *
	 * @return  mixed
	 */
	private function paddleData(Response $response, string $type): mixed
	{
		try
		{
			return $this->getDataFromResponse($response, $type);
		}
		catch (\RuntimeException $e)
		{
			throw new \RuntimeException(
				str_replace((string) $response->getBody(), '(the reply is only in the debug log)', $e->getMessage()), $e->getCode()
			);
		}
	}

	private function paddleDelete(string $path): bool
	{
		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$response = $http->delete($http->getUri('v1/paddle/' . $path)->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $response->getStatusCode() === 204;
	}
}
