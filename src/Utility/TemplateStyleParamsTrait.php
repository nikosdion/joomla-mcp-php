<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Utility;

trait TemplateStyleParamsTrait
{
	/**
	 * Returns the options of the first style of a template.
	 *
	 * Joomla has no form for a new style, only a button which duplicates an existing one, options included. Before 6.2.3 it
	 * cannot store a style without any options.
	 *
	 * @param   HttpDecorator  $http      The HTTP client.
	 * @param   string         $uri       API endpoint URI of the list of styles.
	 * @param   string         $template  The name of the template.
	 *
	 * @return  array
	 */
	private function getTemplateParams(HttpDecorator $http, string $uri, string $template): array
	{
		// Joomla returns only 20 unless told otherwise.
		$response = $http->get($uri . '?page[limit]=1000');

		$this->handlePossibleJoomlaAPIError($response);

		$ids = [];

		foreach ($this->getDataFromResponse($response, 'styles')->data as $style)
		{
			if ($style->attributes->template === $template)
			{
				$ids[] = (int) $style->id;
			}
		}

		if (empty($ids))
		{
			throw new \RuntimeException(sprintf('There is no template “%s”.', $template));
		}

		$response = $http->get($uri . '/' . min($ids));

		$this->handlePossibleJoomlaAPIError($response);

		return (array) $this->getDataFromResponse($response, 'styles')->data->attributes->params;
	}
}
