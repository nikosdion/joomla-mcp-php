<?php
/**
 * @package       joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license       AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Server\Templates;

use Dionysopoulos\Mcp4Joomla\Container\Factory;
use Dionysopoulos\Mcp4Joomla\Utility\AutoLoggingTrait;
use Dionysopoulos\Mcp4Joomla\Utility\GetDataFromResponseTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HandleJoomlaAPIErrorTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HttpDecorator;
use Dionysopoulos\Mcp4Joomla\Utility\JsonInputCompatibilityTrait;
use Dionysopoulos\Mcp4Joomla\Utility\ReadMergeUpdateTrait;
use Dionysopoulos\Mcp4Joomla\Utility\TemplateStyleParamsTrait;
use Dionysopoulos\Mcp4Joomla\Utility\VarToLogTrait;
use PhpMcp\Schema\ToolAnnotations;
use PhpMcp\Server\Attributes\McpTool;
use PhpMcp\Server\Attributes\Schema;

/**
 * MCP elements for Joomla! administrator template style management
 */
class AdminStyles
{
	use HandleJoomlaAPIErrorTrait;
	use GetDataFromResponseTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;
	use ReadMergeUpdateTrait;
	use JsonInputCompatibilityTrait;
	use TemplateStyleParamsTrait;

	#[McpTool(
		name: 'templates_adminstyles_list',
		description: 'List existing administrator template styles',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listStyles(
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/templates/styles/administrator');

		if ($pageLimit !== null)
		{
			$uri->setVar('page[limit]', $pageLimit);
		}

		if ($pageOffset !== null)
		{
			$uri->setVar('page[offset]', $pageOffset);
		}

		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'styles');
	}

	#[McpTool(
		name: 'templates_adminstyles_read',
		description: 'Retrieve the information of the specified administrator template style',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readStyle(
		#[Schema(description: 'The ID of the administrator template style to retrieve')]
		int $id
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/templates/styles/administrator/' . $id);
		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'styles');
	}

	#[McpTool(
		name: 'templates_adminstyles_create',
		description: 'Create a new administrator template style'
	)]
	public function createStyle(
		#[Schema(description: 'The title of the template style')]
		string $title,
		#[Schema(description: 'The template name')]
		string $template,
		#[Schema(description: 'Whether this is the default administrator template style')]
		?bool $home = false,
		#[Schema(description: 'Template style parameters as a JSON string or object. If left out or empty, they are copied from the first style of the same template.')]
		array|string|null $params = null
	)
	{
		$this->autologMCPTool();

		$postData = [
			'title'    => $title,
			'template' => $template,
			'home'     => $home ? '1' : '0',
			'params'   => $this->normaliseJsonObjectInput($params, 'params'),
		];

		$postData = array_filter($postData, fn($v) => $v !== null);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/templates/styles/administrator');

		if (empty($postData['params']))
		{
			$postData['params'] = $this->getTemplateParams($http, (string) $uri, $template);
		}

		$response = $http->post($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'styles');
	}

	#[McpTool(
		name: 'templates_adminstyles_update',
		description: 'Update an existing administrator template style',
		annotations: new ToolAnnotations(idempotentHint: true)
	)]
	public function updateStyle(
		#[Schema(description: 'The ID of the administrator template style to update')]
		int $id,
		#[Schema(description: 'The title of the template style')]
		?string $title = null,
		#[Schema(description: 'The template name')]
		?string $template = null,
		#[Schema(description: 'Whether this is the default administrator template style')]
		?bool $home = null,
		#[Schema(description: 'Template style parameters to change, as a JSON string or object. The others keep their value.')]
		array|string|null $params = null
	)
	{
		$this->autologMCPTool();

		$postData = [
			'title'    => $title,
			'template' => $template,
			'home'     => $home,
			'params'   => $this->normaliseJsonObjectInput($params, 'params'),
		];

		$writableFields = array_keys($postData);
		$postData = array_filter($postData, fn($v) => $v !== null);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/templates/styles/administrator/' . $id);

		$postData = $this->prepareReadMergeUpdatePayload(
			$http, (string) $uri, 'styles', $postData, $writableFields, ['params']
		);

		$response = $http->patch($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'styles');
	}

	#[McpTool(
		name: 'templates_adminstyles_delete',
		description: 'Delete an administrator template style',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deleteStyle(
		#[Schema(description: 'The ID of the administrator template style to delete')]
		int $id
	): bool
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/templates/styles/administrator/' . $id);
		$response = $http->delete($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $response->getStatusCode() === 204;
	}
}
