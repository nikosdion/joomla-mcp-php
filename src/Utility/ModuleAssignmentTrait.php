<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Utility;

trait ModuleAssignmentTrait
{
	/**
	 * Makes the menu items of a module fit the way it is assigned to them.
	 *
	 * Joomla accepts contradictions, and then shows the module on every page or on none.
	 *
	 * @param   array        $data        What we are about to send, including what is already stored.
	 * @param   string|null  $assignment  The assignment the caller asked for.
	 * @param   int[]|null   $assigned    The menu items the caller asked for.
	 *
	 * @return  array  The data to send.
	 */
	private function withMenuAssignment(array $data, ?string $assignment, ?array $assigned): array
	{
		// Joomla returns the excluded menu items as negative numbers, but adds the minus sign by itself when it saves.
		$items = array_values(array_filter(array_map(static fn($id): int => abs((int) $id), $data['assigned'] ?? [])));

		if ($assignment === null && $assigned === null)
		{
			return array_key_exists('assigned', $data) ? ['assigned' => $items] + $data : $data;
		}

		$mode = (string) ($data['assignment'] ?? '0');

		if ($assignment === null && !empty($items) && !in_array($mode, ['1', '-1'], true))
		{
			$mode = '1';
		}

		if (in_array($mode, ['1', '-1'], true))
		{
			if (empty($items))
			{
				throw new \RuntimeException(
					'The assigned argument must have at least one menu item when the assignment is "1" or "-1". Use the assignment "0" for all pages, or "-" for no page.'
				);
			}
		}
		elseif (!empty($assigned))
		{
			throw new \RuntimeException('The assigned argument can only be used with the assignment "1" or "-1".');
		}
		else
		{
			$items = [];
		}

		return ['assignment' => $mode, 'assigned' => $items] + $data;
	}
}
