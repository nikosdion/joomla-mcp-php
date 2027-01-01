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
 * Payments of Paddle Integration (com_paddle), which only exists on Akeeba's own site.
 */
class Payments
{
	use PaddleRequestTrait;
	use VarToLogTrait;
	use AutoLoggingTrait;

	#[McpTool(
		name: 'paddle_payments_list',
		description: 'Paddle Integration (Akeeba\'s own site only): list the payments of customers for their subscriptions',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function listPayments(
		#[Schema(description: 'Search the checkout ID, the coupon, the notes, and the name, username and email address of the customer. Start it with a prefix to search one thing: "subscription:" for a subscription ID, "product:" for a product title, "product_id:" for a product ID, "paddle:" for the checkout ID, "ip:", "coupon:", "id:" for a payment ID, "user_id:" for a user ID, "username:", "email:" or "name:" for the customer, "note:" for the notes. Only one prefix can be used at a time.')]
		?string $filterSearch = null,
		#[Schema(description: 'Filter by state: N = new, P = processed by Paddle but not complete, C = complete, X = cancelled', enum: [null, 'N', 'P', 'C', 'X'])]
		?string $filterState = null,
		#[Schema(description: 'Only payments created at or after this time, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00')]
		?string $filterCreatedAfter = null,
		#[Schema(description: 'Only payments created at or before this time, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00')]
		?string $filterCreatedBefore = null,
		#[Schema(description: 'Only payments paid at or after this time, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00')]
		?string $filterPaidAfter = null,
		#[Schema(description: 'Only payments paid at or before this time, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00')]
		?string $filterPaidBefore = null,
		#[Schema(description: 'Field to order results by', enum: [null, 'id', 'product_title', 'username', 'subscription_id', 'state', 'created', 'paid'])]
		?string $orderBy = null,
		#[Schema(description: 'Sort direction', enum: [null, 'ASC', 'DESC'])]
		?string $orderDirection = null,
		#[Schema(description: 'Maximum number of items to return per page', minimum: 1)]
		?int $pageLimit = null,
		#[Schema(description: 'Starting record offset for pagination (0-based)', minimum: 0)]
		?int $pageOffset = null
	)
	{
		$this->autologMCPTool();

		return $this->paddleList(
			'payments',
			[
				'search'         => $filterSearch,
				'state'          => $filterState,
				'created_after'  => $filterCreatedAfter,
				'created_before' => $filterCreatedBefore,
				'paid_after'     => $filterPaidAfter,
				'paid_before'    => $filterPaidBefore,
			],
			$orderBy, $orderDirection, $pageLimit, $pageOffset
		);
	}

	#[McpTool(
		name: 'paddle_payments_read',
		description: 'Paddle Integration (Akeeba\'s own site only): read a payment of a customer',
		annotations: new ToolAnnotations(readOnlyHint: true)
	)]
	public function readPayment(
		#[Schema(description: 'The ID of the payment to read', minimum: 1)]
		int $id
	)
	{
		$this->autologMCPTool();

		return $this->paddleGet('payments/' . $id, 'payments');
	}

	#[McpTool(
		name: 'paddle_payments_create',
		description: 'Paddle Integration (Akeeba\'s own site only): create the record of a payment. This only changes the record on the site: no money is moved, and Paddle is not told.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function createPayment(
		#[Schema(description: 'The ID of the subscription it pays for', minimum: 1)]
		int $subscriptionId,
		#[Schema(description: 'The state: N = new, P = processed by Paddle but not complete, C = complete, X = cancelled', enum: ['N', 'P', 'C', 'X'])]
		string $state = 'N',
		#[Schema(description: 'Why it is processed but not complete, or cancelled', enum: ['dispute', 'refund', 'risk', 'abandoned_cart', 'other'])]
		string $cancellationReason = 'other',
		#[Schema(description: 'The payment method', enum: ['apple-pay', 'card', 'free', 'paypal', 'wire-transfer', 'bundle', 'unknown'])]
		string $paymentMethod = 'unknown',
		#[Schema(description: 'Also do what a real payment does when its state changes: activate, extend, or end the subscription, change the user groups of the customer, unblock their account, record that they agreed to the terms of service, and email them. Leave it out unless the user asked for this.')]
		bool $runAutomations = false,
		#[Schema(description: 'The ID of the checkout or transaction at Paddle')]
		?string $checkoutId = null,
		#[Schema(description: 'The URL where the customer can pay')]
		?string $paymentUrl = null,
		#[Schema(description: 'When that URL stops working, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00')]
		?string $paymentExpires = null,
		#[Schema(description: 'The URL of the receipt')]
		?string $receiptUrl = null,
		#[Schema(description: 'The amount before the discount', minimum: 0)]
		?float $prediscountAmount = null,
		#[Schema(description: 'The discount', minimum: 0)]
		?float $discountAmount = null,
		#[Schema(description: 'The amount without tax', minimum: 0)]
		?float $netAmount = null,
		#[Schema(description: 'The tax rate, as a percentage', minimum: 0)]
		?float $taxPercent = null,
		#[Schema(description: 'The tax', minimum: 0)]
		?float $taxAmount = null,
		#[Schema(description: 'The amount with tax', minimum: 0)]
		?float $grossAmount = null,
		#[Schema(description: 'Paddle\'s fee', minimum: 0)]
		?float $feeAmount = null,
		#[Schema(description: 'The coupon code')]
		?string $coupon = null,
		#[Schema(description: 'When it was created, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00. The default is now.')]
		?string $created = null,
		#[Schema(description: 'When it was paid, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00')]
		?string $paid = null,
		#[Schema(description: 'The IP address of the customer. The default is the address of the computer this server runs on.')]
		?string $ip = null,
		#[Schema(description: 'The user agent of the customer\'s browser')]
		?string $userAgent = null,
		#[Schema(description: '1 = paid from a mobile device, 0 = not', enum: [null, 0, 1])]
		?int $mobile = null,
		#[Schema(description: 'The two letter country code of the customer')]
		?string $country = null,
		#[Schema(description: 'Notes of the staff about the payment, as HTML')]
		?string $notes = null
	)
	{
		$this->autologMCPTool();

		return $this->paddleSend('post', 'payments', 'payments', [
			'_runAutomations'     => $runAutomations ? 1 : null,
			'subscription_id'     => $subscriptionId,
			'state'               => $state,
			'cancellation_reason' => $cancellationReason,
			'payment_method'      => $paymentMethod,
			'checkout_id'         => $checkoutId,
			'payment_url'         => $paymentUrl,
			'payment_expires'     => $paymentExpires,
			'receipt_url'         => $receiptUrl,
			'prediscount_amount'  => $prediscountAmount,
			'discount_amount'     => $discountAmount,
			'net_amount'          => $netAmount,
			'tax_percent'         => $taxPercent,
			'tax_amount'          => $taxAmount,
			'gross_amount'        => $grossAmount,
			'fee_amount'          => $feeAmount,
			'coupon'              => $coupon,
			'created'             => $created,
			'paid'                => $paid,
			'ip'                  => $ip,
			'ua'                  => $userAgent,
			'mobile'              => $mobile,
			'country'             => $country,
			'notes'               => $notes,
		]);
	}

	#[McpTool(
		name: 'paddle_payments_update',
		description: 'Paddle Integration (Akeeba\'s own site only): change the record of a payment. What is left out stays as it is. This only changes the record on the site: no money is moved, and Paddle is not told.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function updatePayment(
		#[Schema(description: 'The ID of the payment to change', minimum: 1)]
		int $id,
		#[Schema(description: 'The ID of the subscription it pays for', minimum: 1)]
		?int $subscriptionId = null,
		#[Schema(description: 'The new state: N = new, P = processed by Paddle but not complete, C = complete, X = cancelled', enum: [null, 'N', 'P', 'C', 'X'])]
		?string $state = null,
		#[Schema(description: 'Why it is processed but not complete, or cancelled', enum: [null, 'dispute', 'refund', 'risk', 'abandoned_cart', 'other'])]
		?string $cancellationReason = null,
		#[Schema(description: 'The payment method', enum: [null, 'apple-pay', 'card', 'free', 'paypal', 'wire-transfer', 'bundle', 'unknown'])]
		?string $paymentMethod = null,
		#[Schema(description: 'Also do what a real payment does when its state changes: activate, extend, or end the subscription, change the user groups of the customer, unblock their account, record that they agreed to the terms of service, and email them. Leave it out unless the user asked for this.')]
		bool $runAutomations = false,
		#[Schema(description: 'The ID of the checkout or transaction at Paddle')]
		?string $checkoutId = null,
		#[Schema(description: 'The URL where the customer can pay')]
		?string $paymentUrl = null,
		#[Schema(description: 'When that URL stops working, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00. An empty string removes it, or sets a new default date if the payment is new and not free.')]
		?string $paymentExpires = null,
		#[Schema(description: 'The URL of the receipt')]
		?string $receiptUrl = null,
		#[Schema(description: 'The amount before the discount', minimum: 0)]
		?float $prediscountAmount = null,
		#[Schema(description: 'The discount', minimum: 0)]
		?float $discountAmount = null,
		#[Schema(description: 'The amount without tax', minimum: 0)]
		?float $netAmount = null,
		#[Schema(description: 'The tax rate, as a percentage', minimum: 0)]
		?float $taxPercent = null,
		#[Schema(description: 'The tax', minimum: 0)]
		?float $taxAmount = null,
		#[Schema(description: 'The amount with tax', minimum: 0)]
		?float $grossAmount = null,
		#[Schema(description: 'Paddle\'s fee', minimum: 0)]
		?float $feeAmount = null,
		#[Schema(description: 'The coupon code')]
		?string $coupon = null,
		#[Schema(description: 'When it was created, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00')]
		?string $created = null,
		#[Schema(description: 'When it was paid, in UTC, e.g. 2026-01-31 or 2026-01-31 13:00:00. An empty string removes it.')]
		?string $paid = null,
		#[Schema(description: 'The IP address of the customer')]
		?string $ip = null,
		#[Schema(description: 'The user agent of the customer\'s browser')]
		?string $userAgent = null,
		#[Schema(description: '1 = paid from a mobile device, 0 = not', enum: [null, 0, 1])]
		?int $mobile = null,
		#[Schema(description: 'The two letter country code of the customer')]
		?string $country = null,
		#[Schema(description: 'Notes of the staff about the payment, as HTML')]
		?string $notes = null
	)
	{
		$this->autologMCPTool();

		return $this->paddleSend('patch', 'payments/' . $id, 'payments', [
			'_runAutomations'     => $runAutomations ? 1 : null,
			'subscription_id'     => $subscriptionId,
			'state'               => $state,
			'cancellation_reason' => $cancellationReason,
			'payment_method'      => $paymentMethod,
			'checkout_id'         => $checkoutId,
			'payment_url'         => $paymentUrl,
			'payment_expires'     => $paymentExpires,
			'receipt_url'         => $receiptUrl,
			'prediscount_amount'  => $prediscountAmount,
			'discount_amount'     => $discountAmount,
			'net_amount'          => $netAmount,
			'tax_percent'         => $taxPercent,
			'tax_amount'          => $taxAmount,
			'gross_amount'        => $grossAmount,
			'fee_amount'          => $feeAmount,
			'coupon'              => $coupon,
			'created'             => $created,
			'paid'                => $paid,
			'ip'                  => $ip,
			'ua'                  => $userAgent,
			'mobile'              => $mobile,
			'country'             => $country,
			'notes'               => $notes,
		]);
	}

	#[McpTool(
		name: 'paddle_payments_delete',
		description: 'Paddle Integration (Akeeba\'s own site only): permanently delete the record of a payment. This only changes the record on the site: no money is moved, and Paddle is not told.',
		annotations: new ToolAnnotations(destructiveHint: true)
	)]
	public function deletePayment(
		#[Schema(description: 'The ID of the payment to delete', minimum: 1)]
		int $id
	): bool
	{
		$this->autologMCPTool();

		return $this->paddleDelete('payments/' . $id);
	}
}
