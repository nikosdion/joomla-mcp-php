<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Server\Paddle;

use Dionysopoulos\Mcp4Joomla\Utility\AutoLoggingTrait;
use Dionysopoulos\Mcp4Joomla\Utility\PaddleRequestTrait;
use Dionysopoulos\Mcp4Joomla\Utility\VarToLogTrait;
use PhpMcp\Schema\ToolAnnotations;
use PhpMcp\Server\Attributes\McpTool;
use PhpMcp\Server\Attributes\Schema;

/**
 * Sales statistics of Paddle Integration (com_paddle), which only exists on Akeeba's own site.
 */
class Statistics
{
	use PaddleRequestTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;

	#[McpTool(
		name: 'paddle_statistics_read',
		description: 'Paddle Integration (Akeeba\'s own site only): read the sales statistics: totals of recent periods, subscriptions, and the sales per day and product in a range of days',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readStatistics(
		#[Schema(description: 'The first day of the range in UTC, as YYYY-MM-DD. The default is the first day of this month.', pattern: '^\\d{4}-\\d{2}-\\d{2}$')]
		?string $from = null,
		#[Schema(description: 'The last day of the range in UTC, as YYYY-MM-DD. The default is today. The range can be up to 731 days long.', pattern: '^\\d{4}-\\d{2}-\\d{2}$')]
		?string $to = null,
		#[Schema(description: 'Only count the sales of the product with this ID in the daily figures. Everything else in the reply is still about all products.', minimum: 1)]
		?int $productId = null
	)
	{
		$this->autologMCPTool();

		return $this->paddleGet('statistics', 'statistics', ['from' => $from, 'to' => $to, 'product_id' => $productId]);
	}
}
