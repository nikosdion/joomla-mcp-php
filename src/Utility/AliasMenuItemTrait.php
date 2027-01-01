<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Utility;

trait AliasMenuItemTrait
{
	/**
	 * Checks that a menu item of the type "alias" has a target, and gives it the link Joomla itself uses for them.
	 *
	 * @param   array  $data  What we are about to send.
	 *
	 * @return  array  The data to send. Other menu items are left as they are.
	 */
	private function prepareAliasMenuItem(array $data): array
	{
		if (($data['type'] ?? null) !== 'alias')
		{
			return $data;
		}

		if ((int) ($data['params']['aliasoptions'] ?? 0) <= 0)
		{
			throw new \RuntimeException(
				'A menu item of the type "alias" needs the ID of the menu item it points to, e.g. params = {"aliasoptions": 101}.'
			);
		}

		return ['link' => 'index.php?Itemid='] + $data;
	}
}
