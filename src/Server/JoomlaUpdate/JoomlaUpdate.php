<?php
/**
 * @package       joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license       AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Server\JoomlaUpdate;

use Dionysopoulos\Mcp4Joomla\Container\Factory;
use Dionysopoulos\Mcp4Joomla\Utility\AutoLoggingTrait;
use Dionysopoulos\Mcp4Joomla\Utility\ComponentOptionTrait;
use Dionysopoulos\Mcp4Joomla\Utility\GetDataFromResponseTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HandleJoomlaAPIErrorTrait;
use Dionysopoulos\Mcp4Joomla\Utility\HttpDecorator;
use Dionysopoulos\Mcp4Joomla\Utility\VarToLogTrait;
use PhpMcp\Schema\ToolAnnotations;
use PhpMcp\Server\Attributes\McpTool;
use PhpMcp\Server\Attributes\Schema;

/**
 * MCP elements for updating Joomla! itself
 *
 * Joomla's API for this is meant for the update service of joomla.org. It is only there while Automated Updates are on, and
 * uses a token of its own, which is one of the options of Joomla Update.
 */
class JoomlaUpdate
{
	use HandleJoomlaAPIErrorTrait;
	use GetDataFromResponseTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;
	use ComponentOptionTrait;

	/** Downloading, extracting and finalizing an update take longer than other requests. In seconds. */
	private const TIMEOUT = 600;

	#[McpTool(
		name: 'joomlaupdate_healthcheck',
		description: 'Get the versions of Joomla, PHP and the database, and whether the server is ready for an update. Needs Joomla 5.4 or later, with Automated Updates on in the options of Joomla Update.',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function healthcheck()
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');

		return $this->request($http, $this->getUpdateToken($http), 'healthcheck');
	}

	#[McpTool(
		name: 'joomlaupdate_getupdate',
		description: 'Get the version Joomla can be updated to. It is null when there is no update, or the server does not meet its requirements. Needs Joomla 5.4 or later, with Automated Updates on in the options of Joomla Update.',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function getUpdate()
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http = Factory::getContainer()->get('http');

		return $this->request($http, $this->getUpdateToken($http), 'getUpdate');
	}

	#[McpTool(
		name: 'joomlaupdate_install',
		description: 'Update Joomla to the version joomlaupdate_getupdate returned: downloads it, replaces the files of the site, and updates its database. This cannot be undone. Make sure there is a recent backup first. It may take a few minutes. Needs Joomla 5.4 or later, with Automated Updates on in the options of Joomla Update.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function install(
		#[Schema(description: 'The version to install, as returned by joomlaupdate_getupdate, e.g. "6.2.2"', minLength: 1)]
		string $targetVersion,
		#[Schema(description: 'Send an email about the outcome to the user groups chosen in the options of Joomla Update, or to the Super Users if there are none')]
		bool $notify = false
	): array
	{
		$this->autologMCPTool();

		/** @var HttpDecorator $http */
		$http      = Factory::getContainer()->get('http');
		$token     = $this->getUpdateToken($http);
		$available = $this->request($http, $token, 'getUpdate')->data->attributes->availableUpdate ?? null;

		if ($available !== $targetVersion)
		{
			throw new \RuntimeException(sprintf(
				'Joomla does not offer an update to %s. %s',
				$targetVersion, $available === null ? 'There is no update.' : sprintf('It offers %s.', $available)
			));
		}

		$versions = [
			'fromVersion' => $this->request($http, $token, 'healthcheck')->data->attributes->cms_version,
			'toVersion'   => $targetVersion,
		];
		$package  = $this->request($http, $token, 'prepareUpdate', ['targetVersion' => $targetVersion])->data->attributes;

		try
		{
			$this->extract($http, $package->password);
			$this->finalize($http, $token, $versions['fromVersion'], $package->filename);
		}
		catch (\Throwable $e)
		{
			if ($notify)
			{
				$this->notify($http, $token, 'notificationFailed', $versions);
			}

			throw new \RuntimeException(sprintf(
				'The update from %s to %s failed after it had started. The site may have some files of the new version and some of the old one, or an old database. Check it now, and restore a backup if it does not work. %s',
				$versions['fromVersion'], $versions['toVersion'], $e->getMessage()
			), 0, $e);
		}

		if ($notify)
		{
			$this->notify($http, $token, 'notificationSuccess', $versions);
		}

		return $versions;
	}

	/**
	 * Returns the token Joomla wants for these requests, instead of the API token of a user.
	 */
	private function getUpdateToken(HttpDecorator $http): string
	{
		return (string) ($this->getComponentOption($http, 'com_joomlaupdate', 'update_token') ?: throw $this->unavailable());
	}

	private function unavailable(): \RuntimeException
	{
		return new \RuntimeException(
			'Joomla only allows this when it is 5.4 or later, Automated Updates are on in the options of Joomla Update, with the default update channel and stable versions only, and the API user may read these options.'
		);
	}

	/**
	 * Sends a request to the API of Joomla Update.
	 *
	 * @param   array|null  $data  What to POST. Null sends a GET request.
	 */
	private function request(HttpDecorator $http, string $token, string $task, ?array $data = null): object
	{
		$url      = $http->getUri('v1/joomlaupdate/' . $task)->toString();
		$headers  = ['X-JUpdate-Token' => $token];
		$response = $data === null
			? $http->get($url, $headers, self::TIMEOUT)
			: $http->post($url, json_encode($data), $headers + ['Content-Type' => 'application/json'], self::TIMEOUT);

		if ($response->getStatusCode() === 404)
		{
			throw $this->unavailable();
		}

		$this->handlePossibleJoomlaAPIError($response);

		return $this->getDataFromResponse($response);
	}

	/**
	 * Replaces the files of the site with those of the downloaded package.
	 *
	 * Joomla does not do this in its API, but in a separate script, step by step: Joomla itself cannot run in the meantime.
	 */
	private function extract(HttpDecorator $http, string $password): void
	{
		$reply = $this->runExtractScript($http, ['task' => 'startExtract', 'password' => $password]);

		while (!($reply->done ?? false))
		{
			if (empty($reply->instance))
			{
				throw new \RuntimeException('extract.php stopped before it had extracted everything.');
			}

			$reply = $this->runExtractScript(
				$http, ['task' => 'stepExtract', 'password' => $password, 'instance' => $reply->instance]
			);
		}

		$this->runExtractScript($http, ['task' => 'finalizeUpdate', 'password' => $password]);
	}

	private function runExtractScript(HttpDecorator $http, array $data): object
	{
		$response = $http->post(
			rtrim(Factory::getContainer()->get('env')['JOOMLA_BASE_URL'], '/') . '/administrator/components/com_joomlaupdate/extract.php',
			http_build_query($data),
			['Accept' => 'application/json', 'Content-Type' => 'application/x-www-form-urlencoded'],
			self::TIMEOUT
		);
		$reply    = json_decode((string) $response->getBody());

		// The reply itself stays out of the message. It may have the password.
		if (!is_object($reply))
		{
			throw new \RuntimeException(sprintf(
				'administrator/components/com_joomlaupdate/extract.php did not work (HTTP status %d). Something on the server may be blocking it.',
				$response->getStatusCode()
			));
		}

		if (!($reply->status ?? false))
		{
			throw new \RuntimeException('Extracting the files failed: ' . ($reply->message ?? 'unknown error'));
		}

		return $reply;
	}

	/**
	 * Updates the database, and removes old files.
	 */
	private function finalize(HttpDecorator $http, string $token, string $fromVersion, string $fileName): void
	{
		$result = $this->request(
			$http, $token, 'finalizeUpdate', ['fromVersion' => $fromVersion, 'updateFileName' => $fileName]
		)->data->attributes;

		if (!$result->success)
		{
			throw new \RuntimeException('All files were replaced, but finalizing the update failed: ' . implode(' ', (array) $result->errors));
		}
	}

	/**
	 * The update has succeeded or failed by now. A mail which cannot be sent does not change that.
	 */
	private function notify(HttpDecorator $http, string $token, string $task, array $versions): void
	{
		try
		{
			$this->request($http, $token, $task, $versions);
		}
		catch (\Throwable $e)
		{
			Factory::getContainer()->get('log')->warning('Could not send the notification: ' . $e->getMessage());
		}
	}
}
