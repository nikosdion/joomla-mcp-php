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
use Dionysopoulos\Mcp4Joomla\Utility\ReadMergeUpdateTrait;
use Dionysopoulos\Mcp4Joomla\Utility\VarToLogTrait;
use PhpMcp\Schema\ToolAnnotations;
use PhpMcp\Server\Attributes\McpTool;
use PhpMcp\Server\Attributes\Schema;

/**
 * MCP elements for Joomla! content language management
 */
class ContentLanguages
{
	use HandleJoomlaAPIErrorTrait;
	use GetDataFromResponseTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;
	use ReadMergeUpdateTrait;

	#[McpTool(
		name: 'languages_content_list',
		description: 'List existing content languages',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listLanguages(
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/languages/content');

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

		return $this->getDataFromResponse($response, 'languages');
	}

	#[McpTool(
		name: 'languages_content_read',
		description: 'Retrieve the information of the specified content language',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readLanguage(
		#[Schema(description: 'The ID of the content language to retrieve')]
		int $id
	)
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/languages/content/' . $id);
		$response = $http->get($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'languages');
	}

	#[McpTool(
		name: 'languages_content_create',
		description: 'Create a new content language'
	)]
	public function createLanguage(
		#[Schema(description: 'The language code, e.g. "en-GB"')]
		string $langCode,
		#[Schema(description: 'The title of the content language')]
		string $title,
		#[Schema(description: 'The native title of the content language')]
		string $titleNative,
		#[Schema(description: 'The SEF tag for the language, used in URLs. The default is the language code in lower case, e.g. "en-gb".')]
		?string $sef = null,
		#[Schema(description: 'The flag image for the language')]
		?string $image = null,
		#[Schema(description: 'Published state: 0=unpublished, 1=published', enum: [0, 1])]
		int $published = 1,
		#[Schema(description: 'The viewing access level for the language')]
		?int $access = null,
		#[Schema(description: 'Meta description for the language')]
		?string $metadesc = null,
		#[Schema(description: 'Meta keywords for the language')]
		?string $metakey = null,
		#[Schema(description: 'Site name for this language')]
		?string $sitename = null
	)
	{
		$this->autologMCPTool();

		// Joomla requires a SEF tag. The database columns of the image, description and meta description have no default value.
		$postData = [
			'lang_code'    => $langCode,
			'title'        => $title,
			'title_native' => $titleNative,
			'sef'          => $sef ?? strtolower($langCode),
			'image'        => $image ?? '',
			'description'  => '',
			'published'    => $published,
			'access'       => $access ?? 1,
			'metadesc'     => $metadesc ?? '',
			'metakey'      => $metakey,
			'sitename'     => $sitename,
		];

		$postData = array_filter($postData, fn($v) => $v !== null);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/languages/content');

		$response = $http->post($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'languages');
	}

	#[McpTool(
		name: 'languages_content_update',
		description: 'Update an existing content language',
		annotations: new ToolAnnotations(idempotentHint: true)
	)]
	public function updateLanguage(
		#[Schema(description: 'The ID of the content language to update')]
		int $id,
		#[Schema(description: 'The language code, e.g. "en-GB"')]
		?string $langCode = null,
		#[Schema(description: 'The title of the content language')]
		?string $title = null,
		#[Schema(description: 'The native title of the content language')]
		?string $titleNative = null,
		#[Schema(description: 'The SEF tag for the language')]
		?string $sef = null,
		#[Schema(description: 'The flag image for the language')]
		?string $image = null,
		#[Schema(description: 'Published state: 0=unpublished, 1=published', enum: [0, 1])]
		?int $published = null,
		#[Schema(description: 'The viewing access level for the language')]
		?int $access = null,
		#[Schema(description: 'Meta description for the language')]
		?string $metadesc = null,
		#[Schema(description: 'Meta keywords for the language')]
		?string $metakey = null,
		#[Schema(description: 'Site name for this language')]
		?string $sitename = null
	)
	{
		$this->autologMCPTool();

		$postData = [
			'lang_code'    => $langCode,
			'title'        => $title,
			'title_native' => $titleNative,
			'sef'          => $sef,
			'image'        => $image,
			'published'    => $published,
			'access'       => $access,
			'metadesc'     => $metadesc,
			'metakey'      => $metakey,
			'sitename'     => $sitename,
		];

		$writableFields = array_keys($postData);
		$postData = array_filter($postData, fn($v) => $v !== null);

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');
		$uri  = $http->getUri('v1/languages/content/' . $id);

		$before   = $this->readLanguage($id)->data->attributes;
		$postData = $this->prepareReadMergeUpdatePayload($http, (string) $uri, 'languages', $postData, $writableFields);

		$response = $http->patch($uri->toString(), json_encode($postData), ['Content-Type' => 'application/json']);

		// Joomla saves the language, then fails to check it in, because its content languages cannot be checked out. It gives
		// the same status to a language it does not save, and the message is in the language of the site.
		if ($response->getStatusCode() === 400)
		{
			$after     = $this->readLanguage($id);
			$unchanged = array_filter(
				$postData, static fn($value, $field): bool => (string) $value === (string) ($before->$field ?? ''), ARRAY_FILTER_USE_BOTH
			);

			if ($after->data->attributes != $before || count($unchanged) === count($postData))
			{
				return $after;
			}
		}

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response, 'languages');
	}

	#[McpTool(
		name: 'languages_content_delete',
		description: 'Delete a content language',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deleteLanguage(
		#[Schema(description: 'The ID of the content language to delete')]
		int $id
	): bool
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http     = Factory::getContainer()->get('http');
		$uri      = $http->getUri('v1/languages/content/' . $id);
		$response = $http->delete($uri->toString());

		$this->handlePossibleJoomlaAPIError($response);

		return $response->getStatusCode() === 204;
	}
}
