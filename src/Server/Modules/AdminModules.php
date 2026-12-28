<?php
/**
 * @package       joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license       AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Server\Modules;

use Dionysopoulos\Mcp4Joomla\Container\Factory;
use Dionysopoulos\Mcp4Joomla\Utility\AutoLoggingTrait;
use Dionysopoulos\Mcp4Joomla\Utility\GetDataFromResponseTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HandleJoomlaAPIErrorTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HttpDecorator;
use Dionysopoulos\Mcp4Joomla\Utility\JsonInputCompatibilityTrait;
use Dionysopoulos\Mcp4Joomla\Utility\ModuleAssignmentTrait;
use Dionysopoulos\Mcp4Joomla\Utility\ReadMergeUpdateTrait;
use Dionysopoulos\Mcp4Joomla\Utility\VarToLogTrait;
use PhpMcp\Schema\ToolAnnotations;
use PhpMcp\Server\Attributes\McpTool;
use PhpMcp\Server\Attributes\Schema;

/**
 * MCP elements for Joomla! administrator modules management
 */
class AdminModules
{
	use HandleJoomlaAPIErrorTrait;
	use GetDataFromResponseTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;
	use ReadMergeUpdateTrait;
	use JsonInputCompatibilityTrait;
	use ModuleAssignmentTrait;

	/**
	 * What Joomla's own form gives a new module of any type. Joomla cannot store a module without any options, and refuses
	 * one whose layout is not set.
	 */
	private const DEFAULT_PARAMS = [
		'layout'         => '_:default',
		'module_tag'     => 'div',
		'bootstrap_size' => '0',
		'header_tag'     => 'h3',
		'header_class'   => '',
		'style'          => '0',
	];

	#[McpTool(
		name: 'modules_admin_list',
		description: 'List existing administrator modules',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listModules(
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/modules/administrator');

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

		return $this->getDataFromResponse($response, 'modules');
	}

	#[McpTool(
		name: 'modules_admin_read',
		description: 'Retrieve the information of the specified administrator module',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readModule(
		#[Schema(description: 'The ID of the module to retrieve')]
		int $id
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/modules/administrator/' . $id);
		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'modules');
	}

	#[McpTool(
		name: 'modules_admin_create',
		description: 'Create a new administrator module'
	)]
	public function createModule(
		#[Schema(description: 'Module title', minLength: 1, maxLength: 255)]
		string $title,
		#[Schema(description: 'Module type (e.g. mod_menu)', minLength: 1)]
		string $module,
		#[Schema(
			description: 'Publish state: 0=unpublished, 1=published',
			enum: [0, 1]
		)]
		int $published = 1,
		#[Schema(description: 'The Joomla! viewing access level for the module')]
		?int $access = null,
		#[Schema(description: 'The name of the module position, e.g. "cpanel"', maxLength: 50)]
		?string $position = null,
		#[Schema(description: 'Optional note for the module')]
		?string $note = null,
		#[Schema(description: 'Module ordering')]
		?int $ordering = null,
		#[Schema(description: 'Language code for the module, or "*" for all languages', pattern: '^(\*|[a-z]{2}(-[A-Z]{2})?)$')]
		string $language = '*',
		#[Schema(description: 'Where to show the module: "0"=on all pages, "-"=on no page, "1"=only on the pages of the assigned menu items, "-1"=on all pages except those. The default is "1" if there are assigned menu items, otherwise "0".', enum: ['0', '-', '1', '-1'])]
		?string $assignment = null,
		#[Schema(description: 'The IDs of the menu items the assignment is about', items: ['type' => 'integer', 'minimum' => 1], uniqueItems: true)]
		?array $assigned = null,
		#[Schema(description: 'Module parameters as a JSON string or object')]
		array|string|null $params = null
	)
	{
		$this->autologMCPTool();

		$postData = [
			'title'      => $title,
			'module'     => $module,
			// Joomla does not take it from the URL. Without it, it forgets the options of the module's type.
			'client_id'  => 1,
			'published'  => $published,
			'access'     => $access ?? 1,
			'position'   => $position ?? '',
			'note'       => $note,
			'ordering'   => $ordering,
			'language'   => $language,
			'assignment' => $assignment,
			'assigned'   => $assigned,
			'params'     => array_replace(self::DEFAULT_PARAMS, $this->normaliseJsonObjectInput($params, 'params') ?? []),
		];

		$postData = array_filter($postData, fn($v) => $v !== null);
		$postData = $this->withMenuAssignment($postData, $assignment, $assigned);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/modules/administrator');

		$response = $http->post($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'modules');
	}

	#[McpTool(
		name: 'modules_admin_update',
		description: 'Update an existing administrator module',
		annotations: new ToolAnnotations(idempotentHint: true)
	)]
	public function updateModule(
		#[Schema(description: 'The ID of the module to modify')]
		int $id,
		#[Schema(description: 'Module title', minLength: 1, maxLength: 255)]
		?string $title = null,
		#[Schema(description: 'Module type (e.g. mod_menu)', minLength: 1)]
		?string $module = null,
		#[Schema(
			description: 'Publish state: null=no change, 0=unpublished, 1=published, -2=trashed',
			enum: [null, 0, 1, -2]
		)]
		?int $published = null,
		#[Schema(description: 'The Joomla! viewing access level for the module')]
		?int $access = null,
		#[Schema(description: 'The name of the module position, e.g. "cpanel"', maxLength: 50)]
		?string $position = null,
		#[Schema(description: 'Optional note for the module')]
		?string $note = null,
		#[Schema(description: 'Module ordering')]
		?int $ordering = null,
		#[Schema(description: 'Language code for the module, or "*" for all languages', pattern: '^(\*|[a-z]{2}(-[A-Z]{2})?)$')]
		?string $language = null,
		#[Schema(description: 'Where to show the module: null=no change, "0"=on all pages, "-"=on no page, "1"=only on the pages of the assigned menu items, "-1"=on all pages except those', enum: [null, '0', '-', '1', '-1'])]
		?string $assignment = null,
		#[Schema(description: 'The IDs of the menu items the assignment is about. They replace the ones the module has now.', items: ['type' => 'integer', 'minimum' => 1], uniqueItems: true)]
		?array $assigned = null,
		#[Schema(description: 'Module parameters to change, as a JSON string or object. The others keep their value.')]
		array|string|null $params = null
	)
	{
		$this->autologMCPTool();

		$postData = [
			'title'      => $title,
			'module'     => $module,
			'published'  => $published,
			'access'     => $access,
			'position'   => $position,
			'note'       => $note,
			'ordering'   => $ordering,
			'language'   => $language,
			'assignment' => $assignment,
			'assigned'   => $assigned,
			'params'     => $this->normaliseJsonObjectInput($params, 'params'),
		];

		$writableFields = array_keys($postData);
		$postData = array_filter($postData, fn($v) => $v !== null);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/modules/administrator/' . $id);

		$postData = $this->prepareReadMergeUpdatePayload(
			$http, (string) $uri, 'modules', $postData, $writableFields, ['params']
		);

		// Joomla refuses a module with a layout option which is not set, even if we did not change its options.
		$postData['params'] = ($postData['params'] ?? []) + ['layout' => '_:default'];

		// Joomla forgets the menu items unless we send them.
		$postData = $this->withMenuAssignment($postData, $assignment, $assigned);

		$response = $http->patch($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'modules');
	}

	#[McpTool(
		name: 'modules_admin_trash',
		description: 'Moves an administrator module to the trash by setting its state to -2',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function trashModule(
		#[Schema(description: 'The ID of the module to trash')]
		int $id
	)
	{
		$this->autologMCPTool();

		// Joomla refuses to change the state alone, see updateModule().
		return $this->updateModule($id, published: -2);
	}

	#[McpTool(
		name: 'modules_admin_delete',
		description: 'Permanently deletes an administrator module. Automatically trashes it first if needed.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deleteModule(
		#[Schema(description: 'The ID of the module to delete')]
		int $id
	): bool
	{
		$this->autologMCPTool();

		$this->trashModule($id);

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/modules/administrator/' . $id);
		$response = $http->delete($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $response->getStatusCode() === 204;
	}

	#[McpTool(
		name: 'modules_admin_types',
		description: 'List available administrator module types',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listModuleTypes()
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/modules/types/administrator');
		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, null);
	}
}
