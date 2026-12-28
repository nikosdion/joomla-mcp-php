<?php
/**
 * @package       joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license       AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Container;

use Dionysopoulos\Mcp4Joomla\Cli\CliInput;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\NullHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use Pimple\Container;
use Pimple\ServiceProviderInterface;

class LogProvider implements ServiceProviderInterface
{
	public function register(Container $pimple)
	{
		$pimple['log'] = function (Container $c) {
			/** @var CliInput $input */
			$input = $c['input'];

			if (\Phar::running() !== '')
			{
				$defaultLogDirectory = getcwd() . '/log';
			}
			else
			{
				$defaultLogDirectory = __DIR__ . '/../../log';
			}

			$logFile = $input->log;

			if (empty($logFile))
			{
				if (!is_dir($defaultLogDirectory))
				{
					@mkdir($defaultLogDirectory, 0755, true);
				}

				$logFile = is_dir($defaultLogDirectory) ? realpath($defaultLogDirectory) . '/debug.log' : '/dev/null';
			}

			// Nothing is logged if you ask for /dev/null, or if there is no folder to log into. We must not use a rotating
			// file for it: that would be /dev/null-<date>.
			if ($logFile === '/dev/null')
			{
				return new Logger('joomla-mcp-php-debug', [new NullHandler()]);
			}

			$rotatingFileHandler = new RotatingFileHandler(
				filename: $logFile,
				maxFiles: 2,
				level: $input->debug ? Level::Debug : Level::Info
			);
			$rotatingFileHandler->pushProcessor(static function (LogRecord $record) {
				$record->extra['level_pad'] = str_pad($record->level->name, 7);
				return $record;
			});
			$rotatingFileHandler->setFormatter(new LineFormatter(
				format: "%datetime% %extra.level_pad% %message%\n",
				dateFormat: 'Y-m-d H:i:s',
				allowInlineLineBreaks: true,
				ignoreEmptyContextAndExtra: true
			));

			return new Logger('joomla-mcp-php-debug', [$rotatingFileHandler]);
		};
	}
}