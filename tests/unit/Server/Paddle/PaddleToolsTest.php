<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Unit\Server\Paddle;

use Dionysopoulos\Mcp4Joomla\Server\Paddle\Bundles;
use Dionysopoulos\Mcp4Joomla\Server\Paddle\Emails;
use Dionysopoulos\Mcp4Joomla\Server\Paddle\Payments;
use Dionysopoulos\Mcp4Joomla\Server\Paddle\Products;
use Dionysopoulos\Mcp4Joomla\Server\Paddle\Statistics;
use Dionysopoulos\Mcp4Joomla\Server\Paddle\Subscriptions;
use Dionysopoulos\Mcp4Joomla\Server\Paddle\UserNotes;
use Dionysopoulos\Mcp4Joomla\Server\Paddle\Users;
use Dionysopoulos\Mcp4Joomla\Tests\Unit\Stubs\PaddleTestTrait;
use PhpMcp\Server\Attributes\McpTool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The requests which the Paddle tools send, and what they leave out of the replies.
 */
final class PaddleToolsTest extends TestCase
{
	use PaddleTestTrait;

	private const API = 'https://example.com/api/index.php/v1/paddle/';

	/** The type of the records each tool class handles. */
	private const TYPES = [
		Products::class      => 'products',
		Bundles::class       => 'bundles',
		Subscriptions::class => 'subscriptions',
		Payments::class      => 'payments',
		Emails::class        => 'emails',
		Statistics::class    => 'statistics',
		Users::class         => 'users',
		UserNotes::class     => 'usernotes',
	];

	/** Every tool, and whether it only reads. */
	private const TOOLS = [
		'paddle_bundles_create'       => false,
		'paddle_bundles_delete'       => false,
		'paddle_bundles_list'         => true,
		'paddle_bundles_read'         => true,
		'paddle_bundles_update'       => false,
		'paddle_emails_delete'        => false,
		'paddle_emails_list'          => true,
		'paddle_emails_read'          => true,
		'paddle_payments_create'      => false,
		'paddle_payments_delete'      => false,
		'paddle_payments_list'        => true,
		'paddle_payments_read'        => true,
		'paddle_payments_update'      => false,
		'paddle_products_create'      => false,
		'paddle_products_delete'      => false,
		'paddle_products_list'        => true,
		'paddle_products_read'        => true,
		'paddle_products_update'      => false,
		'paddle_statistics_read'      => true,
		'paddle_subscriptions_create' => false,
		'paddle_subscriptions_delete' => false,
		'paddle_subscriptions_list'   => true,
		'paddle_subscriptions_read'   => true,
		'paddle_subscriptions_update' => false,
		'paddle_usernotes_create'     => false,
		'paddle_usernotes_delete'     => false,
		'paddle_usernotes_list'       => true,
		'paddle_usernotes_update'     => false,
		'paddle_users_activate'       => false,
		'paddle_users_list'           => true,
		'paddle_users_mfareset'       => false,
		'paddle_users_passwordreset'  => false,
		'paddle_users_read'           => true,
		'paddle_users_update'         => false,
	];

	public function testToolsAndWhichOnlyRead(): void
	{
		$tools = [];

		foreach (array_keys(self::TYPES) as $class)
		{
			foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method)
			{
				foreach ($method->getAttributes(McpTool::class) as $attribute)
				{
					$tool               = $attribute->newInstance();
					$tools[$tool->name] = $tool->annotations?->readOnlyHint === true;

					$this->assertStringContainsString('Paddle Integration', $tool->description, $tool->name);
				}
			}
		}

		ksort($tools);
		$this->assertSame(self::TOOLS, $tools);
	}

	public static function reads(): array
	{
		return [
			'products, no filters' => [Products::class, 'listProducts', [], 'products'],
			'products, all options' => [
				Products::class, 'listProducts',
				['filterSearch' => 'a&b #1', 'filterAccess' => 1, 'filterEnabled' => 0, 'orderBy' => 'title', 'orderDirection' => 'DESC', 'pageLimit' => 5, 'pageOffset' => 10],
				'products?search=a%26b%20%231&access=1&enabled=0&list[ordering]=title&list[direction]=desc&page[limit]=5&page[offset]=10',
			],
			'one product'  => [Products::class, 'readProduct', ['id' => 3], 'products/3'],
			'bundles'      => [
				Bundles::class, 'listBundles', ['filterSearch' => 'x', 'filterEnabled' => 1, 'orderBy' => 'id'],
				'bundles?search=x&enabled=1&list[ordering]=id',
			],
			'one bundle'   => [Bundles::class, 'readBundle', ['id' => 3], 'bundles/3'],
			'subscriptions' => [
				Subscriptions::class, 'listSubscriptions',
				['filterSearch' => 'x', 'filterProduct' => 1, 'filterUser' => 2, 'filterState' => 'A', 'filterCreatedAfter' => '2026-01-01', 'filterSuspendsBefore' => '2026-02-01'],
				'subscriptions?search=x&product_id=1&user_id=2&state=A&since=2026-01-01&until=2026-02-01',
			],
			'one subscription' => [Subscriptions::class, 'readSubscription', ['id' => 3], 'subscriptions/3'],
			'payments'     => [
				Payments::class, 'listPayments',
				['filterSearch' => 'x', 'filterState' => 'C', 'filterCreatedAfter' => '2026-01-01', 'filterCreatedBefore' => '2026-01-02', 'filterPaidAfter' => '2026-01-03', 'filterPaidBefore' => '2026-01-04'],
				'payments?search=x&state=C&created_after=2026-01-01&created_before=2026-01-02&paid_after=2026-01-03&paid_before=2026-01-04',
			],
			'one payment'  => [Payments::class, 'readPayment', ['id' => 3], 'payments/3'],
			'emails'       => [
				Emails::class, 'listEmails',
				['filterSearch' => 'x', 'filterKey' => 'com_paddle.renew', 'filterSubscription' => 4, 'filterCreatedAfter' => '2026-01-01', 'filterCreatedBefore' => '2026-01-02'],
				'emails?search=x&key=com_paddle.renew&subscription_id=4&created_after=2026-01-01&created_before=2026-01-02',
			],
			'one email'    => [Emails::class, 'readEmail', ['id' => 3], 'emails/3'],
			'statistics'   => [Statistics::class, 'readStatistics', [], 'statistics'],
			'statistics, all options' => [
				Statistics::class, 'readStatistics', ['from' => '2026-01-01', 'to' => '2026-01-31', 'productId' => 2],
				'statistics?from=2026-01-01&to=2026-01-31&product_id=2',
			],
			'users'        => [
				Users::class, 'listUsers',
				[
					'filterSearch' => 'x', 'filterBlocked' => 0, 'filterActivated' => 1, 'filterMfa' => 1, 'filterGroup' => 2,
					'filterRegisteredAfter' => '2026-01-01 00:00:00', 'filterRegisteredBefore' => '2026-01-02 00:00:00',
					'filterLastVisitAfter' => '2026-01-03 00:00:00', 'filterLastVisitBefore' => '2026-01-04 00:00:00',
				],
				'users?search=x&state=0&active=0&mfa=1&group_id=2&registered_after=2026-01-01%2000%3A00%3A00'
				. '&registered_before=2026-01-02%2000%3A00%3A00&lastvisit_after=2026-01-03%2000%3A00%3A00'
				. '&lastvisit_before=2026-01-04%2000%3A00%3A00',
			],
			'one user'     => [Users::class, 'readUser', ['id' => 3], 'users/3'],
			'notes'        => [UserNotes::class, 'listNotes', ['userId' => 3], 'users/3/notes'],
		];
	}

	#[DataProvider('reads')]
	public function testReads(string $class, string $method, array $arguments, string $expected): void
	{
		$type = self::TYPES[$class];
		$data = ['type' => $type, 'id' => '3', 'attributes' => ['title' => 'It']];

		$this->mockHttp->expects($this->once())->method('get')
			->with(self::API . $expected)
			->willReturn(createJoomlaResponse(200, json_encode(['data' => str_starts_with($method, 'list') ? [$data] : $data])));

		$result = (new $class())->{$method}(...$arguments);
		$record = is_array($result->data) ? $result->data[0] : $result->data;

		$this->assertSame('It', $record->attributes->title);
	}

	public static function writes(): array
	{
		return [
			'create product, defaults' => [
				'post', Products::class, 'createProduct', ['title' => 'My Product'], 'products',
				['title' => 'My Product', 'slug' => 'my-product', 'image' => '', 'access' => 1, 'enabled' => 1],
			],
			'create product' => [
				'post', Products::class, 'createProduct',
				['title' => 'P', 'slug' => 's', 'image' => 'i.png', 'description' => 'd', 'productUrl' => '/u', 'paddleProductId' => '12', 'usergroups' => [2, 9], 'access' => 2, 'enabled' => 0, 'ordering' => 4],
				'products',
				['title' => 'P', 'slug' => 's', 'image' => 'i.png', 'description' => 'd', 'product_url' => '/u', 'paddle_product_id' => '12', 'usergroups' => [2, 9], 'access' => 2, 'enabled' => 0, 'ordering' => 4],
			],
			'update product' => ['patch', Products::class, 'updateProduct', ['id' => 3, 'enabled' => 0], 'products/3', ['enabled' => 0]],
			'create product, prices' => [
				'post', Products::class, 'createProduct',
				['title' => 'P', 'price' => 59.9, 'period' => 'P1Y', 'renewalPeriod' => 'P3M', 'renewalGrace' => 'P1M', 'addonDiscount' => 1.5, 'addonNonBundleDiscount' => 2.0, 'renewalDiscount' => 3.0, 'multiRenewalDiscount' => 4.0, 'lateRenewalDiscount' => 0.0, 'fixedExpiration' => '2030-01-31'],
				'products',
				['title' => 'P', 'slug' => 'p', 'image' => '', 'access' => 1, 'enabled' => 1, 'price' => 59.9, 'period' => 'P1Y', 'renewal_period' => 'P3M', 'renewgrace' => 'P1M', 'addon' => 1.5, 'addon_nonbundle' => 2, 'renewal' => 3, 'multirenewal' => 4, 'late_renewal' => 0, 'fixed_expiration' => '2030-01-31'],
			],
			'update product, prices' => [
				'patch', Products::class, 'updateProduct',
				['id' => 3, 'price' => 70.0, 'period' => 'P2Y', 'useDefaultFor' => ['renewal', 'renewgrace'], 'fixedExpiration' => ''],
				'products/3',
				['price' => 70, 'period' => 'P2Y', 'fixed_expiration' => '', 'renewal' => '', 'renewgrace' => ''],
			],
			'create bundle, defaults' => [
				'post', Bundles::class, 'createBundle', ['title' => 'My Bundle'], 'bundles',
				['title' => 'My Bundle', 'slug' => 'my-bundle', 'image' => '', 'enabled' => 1],
			],
			'update bundle' => ['patch', Bundles::class, 'updateBundle', ['id' => 3, 'products' => [1, 2]], 'bundles/3', ['products' => [1, 2]]],
			'create subscription, defaults' => [
				'post', Subscriptions::class, 'createSubscription', ['userId' => 1, 'productId' => 2], 'subscriptions',
				['user_id' => 1, 'product_id' => 2, 'state' => 'N'],
			],
			'update subscription' => [
				'patch', Subscriptions::class, 'updateSubscription', ['id' => 3, 'state' => 'A', 'suspendsOn' => '2027-01-01 00:00:00'],
				'subscriptions/3', ['state' => 'A', 'suspends_on' => '2027-01-01 00:00:00'],
			],
			'create payment, defaults' => [
				'post', Payments::class, 'createPayment', ['subscriptionId' => 3], 'payments',
				['subscription_id' => 3, 'state' => 'N', 'cancellation_reason' => 'other', 'payment_method' => 'unknown'],
			],
			'update payment, no automations' => [
				'patch', Payments::class, 'updatePayment', ['id' => 3, 'state' => 'C'], 'payments/3', ['state' => 'C'],
			],
			'update payment, automations' => [
				'patch', Payments::class, 'updatePayment', ['id' => 3, 'state' => 'C', 'runAutomations' => true], 'payments/3',
				['state' => 'C', '_runAutomations' => 1],
			],
			'clear the paid date' => ['patch', Payments::class, 'updatePayment', ['id' => 3, 'paid' => ''], 'payments/3', ['paid' => '']],
			'update user' => [
				'patch', Users::class, 'updateUser', ['id' => 3, 'block' => 0, 'sendEmail' => 1, 'groups' => [2], 'country' => ''],
				'users/3', ['groups' => [2], 'block' => 0, 'sendEmail' => 1, 'country' => ''],
			],
			'activate user'  => ['post', Users::class, 'activateUser', ['id' => 3], 'users/3/activate', []],
			'reset MFA'      => ['post', Users::class, 'resetMfa', ['id' => 3], 'users/3/mfareset', []],
			'create note'    => ['post', UserNotes::class, 'createNote', ['userId' => 3, 'subject' => 's', 'body' => 'b'], 'users/3/notes', ['subject' => 's', 'body' => 'b']],
			'update note'    => ['patch', UserNotes::class, 'updateNote', ['id' => 3, 'body' => 'b'], 'usernotes/3', ['body' => 'b']],
		];
	}

	#[DataProvider('writes')]
	public function testWrites(string $verb, string $class, string $method, array $arguments, string $path, array $expected): void
	{
		$type = self::TYPES[$class];

		$this->mockHttp->expects($this->once())->method($verb)
			->with(
				self::API . $path,
				$this->callback(function (string $body) use ($expected): bool {
					// An empty body must be an object: com_paddle refuses a list.
					$this->assertStringStartsWith('{', $body);
					$this->assertEquals($expected, json_decode($body, true));

					return true;
				}),
				$this->callback(static fn(array $headers): bool => $headers['Content-Type'] === 'application/json')
			)
			->willReturn(createJoomlaResponse(200, json_encode(['data' => ['type' => $type, 'id' => '3', 'attributes' => ['title' => 'It']]])));

		$this->assertSame('3', (new $class())->{$method}(...$arguments)->data->id);
	}

	public function testPasswordReset(): void
	{
		$this->mockHttp->expects($this->once())->method('post')
			->with(self::API . 'users/3/passwordreset')
			->willReturn(createJoomlaResponse(200, json_encode(
				['data' => ['type' => 'passwordresets', 'id' => '3', 'attributes' => ['link' => 'https://example.com/reset']]]
			)));

		$this->assertSame('https://example.com/reset', (new Users())->resetPassword(3)->data->attributes->link);
	}

	public static function deletes(): array
	{
		return [
			[Products::class, 'deleteProduct', 'products/3'],
			[Bundles::class, 'deleteBundle', 'bundles/3'],
			[Subscriptions::class, 'deleteSubscription', 'subscriptions/3'],
			[Payments::class, 'deletePayment', 'payments/3'],
			[Emails::class, 'deleteEmail', 'emails/3'],
			[UserNotes::class, 'deleteNote', 'usernotes/3'],
		];
	}

	#[DataProvider('deletes')]
	public function testDeletes(string $class, string $method, string $path): void
	{
		$this->mockHttp->expects($this->once())->method('delete')
			->with(self::API . $path)
			->willReturn(createJoomlaResponse(204));

		$this->assertTrue((new $class())->{$method}(3));
	}

	/**
	 * com_paddle's product item has the secret. It must not end up in a conversation.
	 */
	public function testNeverReturnsTheSecretOfAProduct(): void
	{
		$record = ['type' => 'products', 'id' => '3', 'attributes' => ['title' => 'It', 'paddle_secret' => 'hush']];
		$one    = static fn() => createJoomlaResponse(200, json_encode(['data' => $record]));

		$this->mockHttp->method('get')->willReturnCallback(
			static fn(string $url) => str_ends_with($url, '/3') ? $one() : createJoomlaResponse(200, json_encode(['data' => [$record]]))
		);
		$this->mockHttp->method('post')->willReturnCallback($one);
		$this->mockHttp->method('patch')->willReturnCallback($one);

		$tools = new Products();

		foreach ([$tools->listProducts(), $tools->readProduct(3), $tools->createProduct('It'), $tools->updateProduct(3, title: 'It')] as $reply)
		{
			$json = json_encode($reply);
			$this->assertStringContainsString('"It"', $json);
			$this->assertStringNotContainsString('secret', $json);
			$this->assertStringNotContainsString('hush', $json);
		}
	}

	/**
	 * A reply which cannot be used is normally quoted in the error, e.g. when PHP printed a notice before the JSON.
	 */
	public function testErrorsDoNotQuoteTheReply(): void
	{
		$product = ['type' => 'products', 'id' => '3', 'attributes' => ['title' => 'It', 'paddle_secret' => 'hush']];
		$replies = [
			'invalid JSON'           => 'Notice: something ' . json_encode(['data' => $product]),
			'no data'                => json_encode(['product' => $product]),
			'expected type'          => json_encode(['data' => ['type' => 'other'] + $product]),
			'invalid data structure' => json_encode(['data' => 'hush']),
		];

		$this->mockHttp->method('get')->willReturnCallback(
			static function () use (&$body) { return createJoomlaResponse(200, $body); }
		);

		foreach ($replies as $reason => $body)
		{
			try
			{
				(new Products())->readProduct(3);
				$this->fail('There was no error: ' . $reason);
			}
			catch (\RuntimeException $e)
			{
				$this->assertStringContainsString($reason, $e->getMessage());
				$this->assertStringNotContainsString('hush', (string) $e);
			}
		}
	}

	public function testReportsWhyComPaddleRefused(): void
	{
		$this->mockHttp->method('patch')
			->willReturn(createJoomlaResponse(409, '{"errors":[{"title":"staff_account","code":409}]}'));

		$this->expectExceptionMessage('staff_account');

		(new Users())->updateUser(3, name: 'Nope');
	}
}
