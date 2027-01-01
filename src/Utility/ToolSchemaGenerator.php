<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Utility;

use PhpMcp\Server\Utils\SchemaGenerator;

/**
 * Describes the arguments which accept a JSON object, or a string holding one.
 *
 * We declare them as array|string. The library only sees the array, which it takes for a list, so the server refused both
 * objects and strings.
 */
class ToolSchemaGenerator extends SchemaGenerator
{
	public function generate(\ReflectionMethod|\ReflectionFunction $reflection): array
	{
		$schema = parent::generate($reflection);

		foreach ($reflection->getParameters() as $parameter)
		{
			$name = $parameter->getName();
			$type = $parameter->getType();

			if (!$type instanceof \ReflectionUnionType || !isset($schema['properties'][$name]))
			{
				continue;
			}

			$typeNames = array_map(static fn(\ReflectionType $t): string => (string) $t, $type->getTypes());

			if (!in_array('array', $typeNames, true) || !in_array('string', $typeNames, true))
			{
				continue;
			}

			// The array has to stay: by the time the server validates an empty object, it has become an empty list.
			$schema['properties'][$name]['type'] = [
				'object', 'string', 'array', ...($type->allowsNull() ? ['null'] : []),
			];
		}

		return $schema;
	}
}
