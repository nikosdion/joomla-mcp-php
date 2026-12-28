<?php
/**
 * @package       joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license       AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Server\Languages;

use Dionysopoulos\Mcp4Joomla\Container\Factory;
use Dionysopoulos\Mcp4Joomla\Utility\AutoLoggingTrait;
use Dionysopoulos\Mcp4Joomla\Utility\GetDataFromResponseTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HandleJoomlaAPIErrorTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HttpDecorator;
use Dionysopoulos\Mcp4Joomla\Utility\VarToLogTrait;
use PhpMcp\Schema\ToolAnnotations;
use PhpMcp\Server\Attributes\McpTool;
use PhpMcp\Server\Attributes\Schema;

/**
 * MCP elements for Joomla! language package management
 */
class Packages
{
	use HandleJoomlaAPIErrorTrait;
	use GetDataFromResponseTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;

	#[McpTool(
		name: 'languages_packages_list',
		description: 'List available language packages',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listPackages(
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/languages');

		// Joomla finds no page but the first one. It has fewer than 100 packages, so we get them all and make the pages here.
		$uri->setVar('page[limit]', 1000);

		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		$result    = $this->getDataFromResponse($response, 'languages');
		$pageLimit ??= 20;

		return (object) [
			'data' => array_slice($result->data, $pageOffset ?? 0, $pageLimit),
			'meta' => (object) ['total-pages' => (int) ceil(count($result->data) / $pageLimit)],
		];
	}

	#[McpTool(
		name: 'languages_packages_install',
		description: 'Install a language package'
	)]
	public function installPackage(
		#[Schema(description: 'The language package identifier, e.g. "en-GB"')]
		string $package
	)
	{
		$this->autologMCPTool();

		$postData = ['package' => $package];

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/languages');

		$response = $http->post($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'languages');
	}
}
