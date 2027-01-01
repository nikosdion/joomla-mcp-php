<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Paddle Integration (com_paddle), the component which sells subscriptions on Akeeba's own site.
 *
 * Skipped unless E2E_PADDLE=1 in docker/.env. provision.php makes a "zebra" and a "walrus" of each kind of record, which
 * differ in everything. Every filter must find the zebra and leave the walrus out.
 */
final class PaddleTest extends IntegrationTestCase
{
	/** What the read-only tools of the category are. Nothing which changes something may be among them. */
	private const READ_ONLY = [
		'paddle_bundles_list', 'paddle_bundles_read', 'paddle_emails_list', 'paddle_emails_read', 'paddle_payments_list',
		'paddle_payments_read', 'paddle_products_list', 'paddle_products_read', 'paddle_statistics_read',
		'paddle_subscriptions_list', 'paddle_subscriptions_read', 'paddle_usernotes_list', 'paddle_users_list',
		'paddle_users_read',
	];

	/** Sort columns of each list. Those in "zebra" put the zebra first when ascending, those in "walrus" the walrus. */
	private const ORDERS = [
		'products'      => ['zebra' => ['access', 'ordering'], 'walrus' => ['title', 'paddle_product_id']],
		'bundles'       => ['zebra' => ['id', 'ordering'], 'walrus' => ['title']],
		'subscriptions' => [
			'zebra'  => ['id', 'user_id', 'product_id', 'state'],
			'walrus' => ['title', 'username', 'created_on', 'suspends_on'],
		],
		'payments'      => [
			'zebra'  => ['id', 'subscription_id'],
			'walrus' => ['product_title', 'username', 'state', 'created', 'paid'],
		],
		'emails'        => ['zebra' => ['id', 'subscription_id'], 'walrus' => ['key', 'created', 'product_title', 'username']],
		'users'         => [
			'zebra'  => ['id', 'block', 'activation'],
			'walrus' => ['name', 'username', 'email', 'registerDate', 'lastvisitDate'],
		],
	];

	protected function setUp(): void
	{
		if ((self::$site->paddle ?? null) === null)
		{
			$this->markTestSkipped('The Paddle tools are not tested. Set E2E_PADDLE=1 in tests/integration/docker/.env.');
		}
	}

	private static function id(string $animal, string $kind): int
	{
		return self::$site->paddle->{$animal}->{$kind};
	}

	/**
	 * List, option, value. A value such as {product} is the ID of the zebra's record of that kind.
	 */
	public static function filters(): array
	{
		$customer = ['username:paddle-zebra', 'email:paddle-zebra@', 'name:Zebra'];
		$searches = [
			'products'      => ['Zebra & Ελλ', 'Ελληνικά #1', 'a+b', 'striped', 'id:{product}', 'paddle:zebra1'],
			'bundles'       => ['Zebra', 'striped', 'id:{bundle}'],
			'subscriptions' => ['Zebra & Ελλ', 'striped', 'paddle-zebra', 'id:{subscription}', 'user_id:{user}', 'note:striped', ...$customer],
			'payments'      => [
				'striped', 'paddle-zebra', 'id:{payment}', 'subscription:{subscription}', 'product:Zebra &', 'product_id:{product}',
				'paddle:zebra-checkout', 'ip:192.0.2', 'coupon:ZEBRA', 'user_id:{user}', 'note:striped', ...$customer,
			],
			'emails'        => [
				'Striped', 'paddle-zebra', 'id:{email}', 'subscription:{subscription}', 'product:Zebra &', 'product_id:{product}',
				'subject:Striped', 'body:striped', 'user_id:{user}', ...$customer,
			],
			'users'         => ['Zebra', 'paddle-zebra@', 'id:{user}', 'username:paddle-zebra'],
		];
		$others   = [
			'products'      => ['filterAccess' => 1, 'filterEnabled' => 1],
			'bundles'       => ['filterEnabled' => 1],
			'subscriptions' => [
				'filterProduct' => '{product}', 'filterUser' => '{user}', 'filterState' => 'A',
				'filterCreatedAfter' => '2025-12-31',
			],
			'payments'      => [
				'filterState' => 'C', 'filterCreatedAfter' => '2026-01-10 10:00:00', 'filterPaidAfter' => '2026-01-10 11:00:00',
				'filterPaidBefore' => '2026-01-10 11:00:00',
			],
			'emails'        => [
				'filterKey' => 'com_paddle.renew', 'filterSubscription' => '{subscription}', 'filterCreatedAfter' => '2026-01-10T10:00',
			],
			'users'         => [
				'filterBlocked' => 0, 'filterActivated' => 1, 'filterMfa' => 1, 'filterGroup' => 3,
				'filterRegisteredAfter' => '2025-01-01 00:00:00', 'filterLastVisitAfter' => '2025-01-01 00:00:00',
			],
		];
		$rows     = [];

		foreach ($searches as $list => $texts)
		{
			foreach ($texts as $text)
			{
				$rows[$list . ' filterSearch ' . $text] = [$list, 'filterSearch', $text, 'zebra', 'walrus'];
			}

			foreach ($others[$list] as $option => $value)
			{
				$rows[$list . ' ' . $option] = [$list, $option, $value, 'zebra', 'walrus'];
			}
		}

		// These can only find the older one.
		return $rows + [
			'subscriptions filterSuspendsBefore' => ['subscriptions', 'filterSuspendsBefore', '2025-01-10 10:00:00', 'walrus', 'zebra'],
			'payments filterCreatedBefore'       => ['payments', 'filterCreatedBefore', '2024-01-10 10:00:00', 'walrus', 'zebra'],
			'emails filterCreatedBefore'         => ['emails', 'filterCreatedBefore', '2024-01-10T10:00', 'walrus', 'zebra'],
			'users filterRegisteredBefore'       => ['users', 'filterRegisteredBefore', '2024-12-31 00:00:00', 'walrus', 'zebra'],
			'users filterLastVisitBefore'        => ['users', 'filterLastVisitBefore', '2024-12-31 00:00:00', 'walrus', 'zebra'],
		];
	}

	#[DataProvider('filters')]
	public function testFilter(string $list, string $option, mixed $value, string $found, string $leftOut): void
	{
		if (is_string($value) && preg_match('/\{(\w+)\}/', $value, $matches))
		{
			$value = str_replace($matches[0], (string) self::id('zebra', $matches[1]), $value);
			$value = ctype_digit($value) ? (int) $value : $value;
		}

		$kind = rtrim($list, 's');
		$ids  = self::listIds('paddle_' . $list . '_list', [$option => $value, 'pageLimit' => 100]);

		$this->assertContains((string) self::id($found, $kind), $ids, 'The filter does not find what it must find.');
		$this->assertNotContains((string) self::id($leftOut, $kind), $ids, 'The filter is ignored.');
	}

	public static function orders(): array
	{
		$rows = [];

		foreach (self::ORDERS as $list => $firsts)
		{
			foreach ($firsts as $first => $columns)
			{
				foreach ($columns as $column)
				{
					$rows[$list . ' ' . $column] = [$list, $column, $first];
				}
			}
		}

		return $rows;
	}

	#[DataProvider('orders')]
	public function testOrder(string $list, string $column, string $first): void
	{
		$kind     = rtrim($list, 's');
		$animals  = [(string) self::id('zebra', $kind) => 'zebra', (string) self::id('walrus', $kind) => 'walrus'];
		$expected = $first === 'zebra' ? ['zebra', 'walrus'] : ['walrus', 'zebra'];

		foreach (['ASC' => $expected, 'DESC' => array_reverse($expected)] as $direction => $order)
		{
			$ids = self::listIds(
				'paddle_' . $list . '_list', ['orderBy' => $column, 'orderDirection' => $direction, 'pageLimit' => 100]
			);

			$this->assertSame(
				$order, array_values(array_filter(array_map(static fn(string $id): ?string => $animals[$id] ?? null, $ids))), $direction
			);
		}
	}

	/**
	 * A new option of a list tool needs a row in the tables above.
	 */
	public function testEveryFilterAndSortColumnIsTested(): void
	{
		$tools = self::$mcp->listTools();

		foreach (self::ORDERS as $list => $columns)
		{
			$properties = (array) $tools['paddle_' . $list . '_list']->inputSchema->properties;

			$this->assertEqualsCanonicalizing(
				array_merge(...array_values($columns)), $properties['orderBy']->anyOf[0]->enum
			);

			foreach (preg_grep('/^filter/', array_keys($properties)) as $option)
			{
				$this->assertNotEmpty(preg_grep('/^' . $list . ' ' . $option . '\b/', array_keys(self::filters())), $list . ' ' . $option);
			}
		}
	}

	public function testPages(): void
	{
		$all = self::listIds('paddle_products_list', ['orderBy' => 'title']);

		$this->assertGreaterThan(1, count($all));
		$this->assertSame(
			[$all[1]], self::listIds('paddle_products_list', ['orderBy' => 'title', 'pageLimit' => 1, 'pageOffset' => 1])
		);
	}

	public function testReadOnlyToolsWithNonDestructive(): void
	{
		$server = self::startServer(['--categories=Paddle', '--non-destructive']);
		$tools  = preg_grep('/^paddle_/', array_keys($server->listTools()));
		$server->close();

		$this->assertEqualsCanonicalizing(self::READ_ONLY, $tools);
	}

	public function testReadsEveryKindOfRecord(): void
	{
		$zebra = self::$site->paddle->zebra;
		$read  = static fn(string $kind): object => self::call('paddle_' . $kind . 's_read', ['id' => $zebra->{$kind}])->data->attributes;

		$this->assertSame('Zebra & Ελληνικά #1 a+b', $read('product')->title);
		$this->assertSame('Zebra Bundle', $read('bundle')->title);
		$this->assertSame('paddle-zebra', $read('subscription')->username);
		$this->assertSame('ZEBRA10', $read('payment')->coupon);
		$this->assertSame('striped body', $read('email')->body);
		$this->assertSame('paddle-zebra@example.test', $read('user')->email);
	}

	public function testStatistics(): void
	{
		$read = static fn(array $arguments): object => self::call('paddle_statistics_read', $arguments)->data->attributes;

		$this->assertObjectHasProperty('subscriptions', $read([]));

		$range = ['from' => '2026-01-10', 'to' => '2026-01-10'];
		$zebra = $read($range + ['productId' => self::id('zebra', 'product')]);
		$other = $read($range + ['productId' => self::id('walrus', 'product')]);

		$this->assertCount(1, $zebra->daily);
		$this->assertSame('2026-01-10', $zebra->daily[0]->date);
		$this->assertSame(1, $zebra->daily[0]->payments);
		$this->assertSame(0, array_sum(array_column($other->daily, 'payments')));

		// The description of the tool says that the rest is about all products.
		foreach (['periods', 'derived', 'subscriptions', 'products'] as $key)
		{
			$this->assertEquals($zebra->{$key}, $other->{$key}, $key);
		}
	}

	public function testNeverShowsTheSecretOfAProduct(): void
	{
		$id = self::id('zebra', 'product');

		// Otherwise the rest would prove nothing.
		$this->assertStringContainsString('zebra-secret', json_encode(self::rawGet('products/' . $id)));

		$this->assertStringNotContainsString('secret', json_encode(self::call('paddle_products_read', ['id' => $id])));
		$this->assertStringNotContainsString('secret', json_encode(self::call('paddle_products_list')));
	}

	public function testProductLifeCycle(): void
	{
		$product = self::call('paddle_products_create', ['title' => 'New Product ' . self::$unique])->data;
		$id      = (int) $product->id;
		$this->afterwards('paddle_products_delete', ['id' => $id]);

		$this->assertSame('new-product-' . self::$unique, $product->attributes->slug);
		$this->assertEquals(1, $product->attributes->enabled);
		$this->assertEquals(1, $product->attributes->access);

		self::patch('paddle/products/' . $id, ['paddle_secret' => 'keep me']);
		self::call('paddle_products_update', [
			'id' => $id, 'usergroups' => [2, 3], 'paddleProductId' => '1234', 'productUrl' => 'https://www.example.test/p',
			'description' => '<p>Described</p>', 'access' => 2, 'ordering' => 9,
		]);
		$before = (array) self::rawGet('products/' . $id)->data->attributes;
		self::call('paddle_products_update', ['id' => $id, 'title' => 'Renamed ' . self::$unique]);
		$after = (array) self::rawGet('products/' . $id)->data->attributes;

		$this->assertSame('1234', $before['paddle_product_id']);
		$this->assertStringContainsString('3', json_encode($before['usergroups']));
		$this->assertSame('keep me', $after['paddle_secret']);
		$this->assertOnlyChanged(['title' => 'Renamed ' . self::$unique], $before, $after);

		$this->assertTrue(self::call('paddle_products_delete', ['id' => $id]));
		self::callExpectingError('paddle_products_read', ['id' => $id]);
	}

	public function testPricesOfAProduct(): void
	{
		$own    = [
			'price' => 59.9, 'period' => 'P6M', 'renewal_period' => 'P2M', 'renewgrace' => 'P2W', 'addon' => 11.5,
			'addon_nonbundle' => 12, 'renewal' => 13, 'multirenewal' => 14, 'late_renewal' => 0,
		];
		$values = static fn(object $product): array => array_replace($own, array_intersect_key((array) $product->attributes, $own));
		$new    = self::call('paddle_products_create', [
			'title' => 'Priced ' . self::$unique, 'price' => 59.9, 'period' => 'P6M', 'renewalPeriod' => 'P2M', 'renewalGrace' => 'P2W',
			'addonDiscount' => 11.5, 'addonNonBundleDiscount' => 12, 'renewalDiscount' => 13, 'multiRenewalDiscount' => 14,
			'lateRenewalDiscount' => 0, 'fixedExpiration' => '2030-01-31 13:00:00',
		])->data;
		$id     = (int) $new->id;
		$this->afterwards('paddle_products_delete', ['id' => $id]);

		$this->assertEquals($own, $values($new));
		$this->assertSame('2030-01-31 13:00:00', $new->attributes->fixed_expiration);
		$this->assertSame('EUR', $new->attributes->currency);
		$this->assertEqualsCanonicalizing(array_keys($own), array_keys((array) $new->attributes->defaults));

		$listed = array_column(self::call('paddle_products_list', ['filterSearch' => 'id:' . $id])->data, null, 'id')[$id];
		$this->assertEquals($own, $values($listed));

		$changed = self::call('paddle_products_update', ['id' => $id, 'price' => 70])->data;
		$this->assertEquals(array_replace($own, ['price' => 70]), $values($changed));
		$this->assertSame('2030-01-31 13:00:00', $changed->attributes->fixed_expiration);

		$changed = self::call(
			'paddle_products_update', ['id' => $id, 'useDefaultFor' => array_keys($own), 'fixedExpiration' => '']
		)->data;
		$this->assertSame(array_fill_keys(array_keys($own), null), $values($changed));
		$this->assertNull($changed->attributes->fixed_expiration);
	}

	public function testDoesNotDeleteAProductWithSubscriptions(): void
	{
		self::callExpectingError('paddle_products_delete', ['id' => self::id('zebra', 'product')]);
		self::call('paddle_products_read', ['id' => self::id('zebra', 'product')]);
	}

	public function testBundleLifeCycle(): void
	{
		$products = [self::id('zebra', 'product'), self::id('walrus', 'product')];
		$bundle   = self::call('paddle_bundles_create', ['title' => 'New Bundle ' . self::$unique])->data;
		$id       = (int) $bundle->id;
		$this->afterwards('paddle_bundles_delete', ['id' => $id]);

		$this->assertSame('new-bundle-' . self::$unique, $bundle->attributes->slug);
		$this->assertEquals(1, $bundle->attributes->enabled);

		self::call('paddle_bundles_update', ['id' => $id, 'products' => $products]);
		$before = (array) self::rawGet('bundles/' . $id)->data->attributes;
		self::call('paddle_bundles_update', ['id' => $id, 'enabled' => 0]);
		$after = (array) self::rawGet('bundles/' . $id)->data->attributes;

		$this->assertEquals($products, array_values((array) $before['products']));
		$this->assertOnlyChanged(['enabled' => 0], $before, $after);

		$this->assertTrue(self::call('paddle_bundles_delete', ['id' => $id]));
		self::callExpectingError('paddle_bundles_read', ['id' => $id]);
	}

	public function testSubscriptionLifeCycle(): void
	{
		$userId       = self::id('spare', 'user');
		$groups       = static fn(): array => self::call('paddle_users_read', ['id' => $userId])->data->attributes->groupIds;
		$subscription = self::call(
			'paddle_subscriptions_create', ['userId' => $userId, 'productId' => self::id('zebra', 'product')]
		)->data;
		$id           = (int) $subscription->id;
		$this->afterwards('paddle_subscriptions_delete', ['id' => $id]);

		$this->assertSame('N', $subscription->attributes->state);
		$this->assertNotEmpty($subscription->attributes->created_on);
		$this->assertNotEmpty($subscription->attributes->suspends_on);
		$this->assertNotContains(3, $groups());

		$changed = self::call('paddle_subscriptions_update', [
			'id' => $id, 'createdOn' => '2026-02-01 08:00:00', 'suspendsOn' => '2027-02-01 08:00:00', 'notes' => '<p>Noted</p>',
		])->data->attributes;
		$this->assertSame('2026-02-01 08:00:00', $changed->created_on);
		$this->assertSame('2027-02-01 08:00:00', $changed->suspends_on);

		$before = (array) self::rawGet('subscriptions/' . $id)->data->attributes;
		self::call('paddle_subscriptions_update', ['id' => $id, 'state' => 'A']);
		$this->assertOnlyChanged(['state' => 'A'], $before, (array) self::rawGet('subscriptions/' . $id)->data->attributes);
		$this->assertContains(3, $groups(), 'The customer did not get the user group of the product.');

		self::call('paddle_subscriptions_update', ['id' => $id, 'state' => 'E']);
		$this->assertNotContains(3, $groups(), 'The customer kept the user group of the product.');

		$this->assertTrue(self::call('paddle_subscriptions_delete', ['id' => $id]));
		self::callExpectingError('paddle_subscriptions_read', ['id' => $id]);
	}

	/**
	 * What the description of paddle_subscriptions_delete warns about.
	 */
	public function testDeletingASubscription(): void
	{
		self::callExpectingError('paddle_subscriptions_delete', ['id' => self::id('zebra', 'subscription')]);
		self::call('paddle_subscriptions_read', ['id' => self::id('zebra', 'subscription')]);

		$userId = self::id('spare', 'user');
		$this->afterwards('paddle_users_update', ['id' => $userId, 'groups' => [2]]);
		$id = (int) self::call(
			'paddle_subscriptions_create', ['userId' => $userId, 'productId' => self::id('zebra', 'product'), 'state' => 'A']
		)->data->id;

		$this->assertTrue(self::call('paddle_subscriptions_delete', ['id' => $id]));
		$this->assertContains(3, self::call('paddle_users_read', ['id' => $userId])->data->attributes->groupIds);
	}

	public function testPaymentLifeCycle(): void
	{
		$subscriptionId = (int) self::call(
			'paddle_subscriptions_create', ['userId' => self::id('spare', 'user'), 'productId' => self::id('zebra', 'product')]
		)->data->id;
		$this->afterwards('paddle_subscriptions_delete', ['id' => $subscriptionId]);
		$state   = static fn(): string => self::call('paddle_subscriptions_read', ['id' => $subscriptionId])->data->attributes->state;
		$payment = self::call('paddle_payments_create', ['subscriptionId' => $subscriptionId])->data;
		$id      = (int) $payment->id;
		$this->afterwards('paddle_payments_delete', ['id' => $id]);

		$this->assertSame('N', $payment->attributes->state);
		$this->assertSame('unknown', $payment->attributes->payment_method);

		self::call('paddle_payments_update', [
			'id' => $id, 'checkoutId' => 'abc', 'paymentMethod' => 'card', 'prediscountAmount' => 60.0, 'discountAmount' => 10.0,
			'netAmount' => 50.0, 'taxPercent' => 24.0, 'taxAmount' => 12.0, 'grossAmount' => 62.0, 'feeAmount' => 2.5, 'coupon' => 'TENNER',
			'country' => 'GR', 'ip' => '192.0.2.99', 'userAgent' => 'Browser/1.0', 'mobile' => 1, 'created' => '2026-02-01 08:00:00',
			'receiptUrl' => 'https://www.example.test/receipt', 'notes' => '<p>Noted</p>',
		]);
		$before = (array) self::rawGet('payments/' . $id)->data->attributes;
		$this->assertEquals(62, $before['gross_amount']);
		$this->assertSame('192.0.2.99', $before['ip']);
		$this->assertSame('Browser/1.0', $before['ua']);

		// Changes the payment only.
		self::call('paddle_payments_update', ['id' => $id, 'state' => 'C', 'paid' => '2026-02-01 09:00:00']);
		$after = (array) self::rawGet('payments/' . $id)->data->attributes;
		$this->assertOnlyChanged(['state' => 'C', 'paid' => '2026-02-01 09:00:00'], $before, $after);
		$this->assertSame('N', $state(), 'The automations ran without being asked for.');

		self::call('paddle_payments_update', ['id' => $id, 'state' => 'P', 'paid' => '']);
		$this->assertNull(self::rawGet('payments/' . $id)->data->attributes->paid);

		self::call('paddle_payments_update', ['id' => $id, 'state' => 'C', 'runAutomations' => true]);
		$this->assertSame('A', $state(), 'The automations did not run.');

		$this->assertTrue(self::call('paddle_payments_delete', ['id' => $id]));
		self::callExpectingError('paddle_payments_read', ['id' => $id]);
	}

	public function testDeletesAnEmail(): void
	{
		$id = self::id('spare', 'email');

		$this->assertTrue(self::call('paddle_emails_delete', ['id' => $id]));
		self::callExpectingError('paddle_emails_read', ['id' => $id]);
	}

	public function testUserActions(): void
	{
		// Not the spare: saving a payment of theirs may activate them.
		$id   = self::id('dormant', 'user');
		$user = static fn(): object => self::call('paddle_users_read', ['id' => $id])->data->attributes;

		$this->assertFalse($user()->activated);
		$this->assertTrue(self::call('paddle_users_activate', ['id' => $id])->data->attributes->activated);
		$this->assertFalse($user()->block);

		$this->assertTrue($user()->mfa);
		$this->assertFalse(self::call('paddle_users_mfareset', ['id' => $id])->data->attributes->mfa);

		$reset = self::call('paddle_users_passwordreset', ['id' => $id])->data->attributes;
		$this->assertStringContainsString($reset->token, $reset->link);
	}

	public function testUserUpdate(): void
	{
		$id     = self::id('spare', 'user');
		$before = (array) self::rawGet('users/' . $id)->data->attributes;
		self::call('paddle_users_update', ['id' => $id, 'name' => 'Renamed', 'country' => 'GR']);
		$this->assertOnlyChanged(
			['name' => 'Renamed', 'country' => 'GR'], $before, (array) self::rawGet('users/' . $id)->data->attributes
		);

		self::call('paddle_users_update', ['id' => $id, 'name' => $before['name'], 'country' => '']);
		$this->assertOnlyChanged([], $before, (array) self::rawGet('users/' . $id)->data->attributes);
	}

	public function testSaysWhyComPaddleRefuses(): void
	{
		$this->assertStringContainsString(
			'staff_account', self::callExpectingError('paddle_users_update', ['id' => self::$site->adminId, 'name' => 'Nope'])
		);
		$this->assertStringContainsString('user_not_found', self::callExpectingError('paddle_users_read', ['id' => 99999999]));
	}

	public function testUserNoteLifeCycle(): void
	{
		$userId = self::id('zebra', 'user');
		$notes  = static fn(): array => self::call('paddle_usernotes_list', ['userId' => $userId])->data;

		$this->assertSame([], $notes());

		$id = (int) self::call('paddle_usernotes_create', ['userId' => $userId, 'subject' => 'Subject', 'body' => '<p>Body</p>'])->data->id;
		$this->afterwards('paddle_usernotes_delete', ['id' => $id]);
		self::call('paddle_usernotes_update', ['id' => $id, 'subject' => 'Changed & Ελληνικά']);

		$this->assertCount(1, $notes());
		$this->assertSame('Changed & Ελληνικά', $notes()[0]->attributes->subject);
		$this->assertSame('<p>Body</p>', $notes()[0]->attributes->body);

		$this->assertTrue(self::call('paddle_usernotes_delete', ['id' => $id]));
		$this->assertSame([], $notes());
	}

	/**
	 * @param   array<string, mixed>  $changes  What must have changed, and to what
	 */
	private function assertOnlyChanged(array $changes, array $before, array $after): void
	{
		foreach (['modified', 'modified_by'] as $field)
		{
			unset($before[$field], $after[$field]);
		}

		$this->assertEquals(array_replace($before, $changes), $after);
	}

	/**
	 * What the API returns, without our tools.
	 */
	private static function rawGet(string $path): object
	{
		return json_decode(
			(string) file_get_contents(self::$site->url . '/api/index.php/v1/paddle/' . $path, false, stream_context_create(['http' => [
				'header' => ['Accept: application/vnd.api+json', 'X-Joomla-Token: ' . self::$site->token],
			]])),
			false, flags: JSON_THROW_ON_ERROR
		);
	}
}
