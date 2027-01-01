<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Utility;

trait ComponentOptionTrait
{
	/**
	 * Returns one option of a component, or null if it is not set or we may not read it.
	 *
	 * @param   HttpDecorator  $http       The HTTP client.
	 * @param   string         $component  The name of the component, e.g. com_users.
	 * @param   string         $option     The name of the option.
	 *
	 * @return  mixed
	 */
	private function getComponentOption(HttpDecorator $http, string $component, string $option): mixed
	{
		$uri = $http->getUri('v1/config/' . $component);

		// Each option is an item in a list, and Joomla returns only 20 unless told otherwise.
		$uri->setVar('page[limit]', 1000);

		try
		{
			$response = $http->get($uri->toString());
			$this->handlePossibleJoomlaAPIError($response);
			$items = $this->getDataFromResponse($response)->data;
		}
		catch (\RuntimeException)
		{
			return null;
		}

		foreach (is_array($items) ? $items : [] as $item)
		{
			if (isset($item->attributes->$option))
			{
				return $item->attributes->$option;
			}
		}

		return null;
	}
}
