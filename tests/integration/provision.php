<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

/**
 * Prepares the throwaway site for the integration tests. docker/run.sh runs this inside the site's php container.
 *
 * It only makes what our own tools cannot: an API token, a user registered in the past, ticket categories, records of
 * Paddle Integration, and the kinds of records listed below. The tests create everything else through the MCP server.
 *
 * Prints what the tests need to know as JSON. That includes the API token, so the output goes to a file, never to a log.
 */

declare(strict_types=1);

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Asset;
use Joomla\CMS\Table\Category;
use Joomla\CMS\Table\Menu;
use Joomla\CMS\User\User;
use Joomla\Console\Application;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

const _JEXEC = 1;
const JPATH_BASE = __DIR__;

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

// The output goes to a file. An error must be seen, and make docker/run.sh stop.
set_exception_handler(static function (Throwable $e): void {
	fwrite(STDERR, $e . "\n");
	exit(1);
});

$container = Factory::getContainer();

$container->alias('session', 'session.cli')
	->alias('JSession', 'session.cli')
	->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
	->alias(\Joomla\Session\Session::class, 'session.cli')
	->alias(\Joomla\Session\SessionInterface::class, 'session.cli');

$app                  = $container->get(Application::class);
Factory::$application = $app;
// The console application only does this when it runs a command, and we never run one.
$app->createExtensionNamespaceMap();

/** @var \Joomla\Database\DatabaseDriver $db */
$db = $container->get(DatabaseInterface::class);

// ---- The plugins which the API needs.
$db->setQuery(
	$db->createQuery()
		->update($db->quoteName('#__extensions'))
		->set($db->quoteName('enabled') . ' = 1')
		->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
		->where(
			'(' . $db->quoteName('folder') . ' IN (' . $db->quote('webservices') . ', ' . $db->quote('api-authentication') . ')'
			. ' OR (' . $db->quoteName('folder') . ' = ' . $db->quote('user') . ' AND ' . $db->quoteName('element') . ' = ' . $db->quote('token') . '))'
		)
)->execute();

// ---- The Super User's API token.
$adminId = (int) $db->setQuery(
	$db->createQuery()
		->select('MIN(' . $db->quoteName('user_id') . ')')
		->from($db->quoteName('#__user_usergroup_map'))
		->where($db->quoteName('group_id') . ' = 8')
)->loadResult();

$seed = base64_encode(random_bytes(32));

foreach (['joomlatoken.token' => $seed, 'joomlatoken.enabled' => '1'] as $key => $value)
{
	// Not JSON-encoded: that is how Joomla's own token plugin stores them.
	$row = (object) ['user_id' => $adminId, 'profile_key' => $key, 'profile_value' => $value, 'ordering' => 0];
	$db->insertObject('#__user_profiles', $row);
}

$token = base64_encode(
	'sha256:' . $adminId . ':' . hash_hmac('sha256', base64_decode($seed), (string) $app->get('secret'))
);

// ---- A customer, registered two years ago.
$customer = new User();
$details  = [
	'name'     => 'Test Customer',
	'username' => 'customer',
	'email'    => 'customer@example.test',
	'password' => 'End2End-Test-Passw0rd',
	'groups'   => [2],
];
$customer->bind($details);

if (!$customer->save())
{
	throw new RuntimeException('Could not create the customer: ' . $customer->getError());
}

$customerId   = (int) $customer->id;
$registeredOn = gmdate('Y-m-d H:i:s', time() - 2 * 365 * 86400);
$db->setQuery(
	$db->createQuery()
		->update($db->quoteName('#__users'))
		->set($db->quoteName('registerDate') . ' = :registeredOn')
		->where($db->quoteName('id') . ' = :id')
		->bind(':registeredOn', $registeredOn)
		->bind(':id', $customerId, ParameterType::INTEGER)
)->execute();

// ---- Records of which there are two: zebra, which the filters must find, and walrus, which they must leave out. See
// src/Records.php.
$createCategory = static function (string $extension, string $title) use ($db): int {
	$category = new Category($db);
	$category->setLocation(1, 'last-child');

	$saved = $category->save([
		'parent_id'   => 1,
		'extension'   => $extension,
		'title'       => $title,
		'alias'       => strtolower($title),
		'published'   => 1,
		'access'      => 1,
		'language'    => '*',
		'params'      => '{}',
		'metadata'    => '{}',
		'description' => '',
	]);

	if (!$saved)
	{
		throw new RuntimeException('Could not create the category: ' . $category->getError());
	}

	return (int) $category->id;
};

// We only give values to the columns which matter.
$db->setQuery("SET SESSION sql_mode = ''")->execute();

$now     = gmdate('Y-m-d H:i:s');
$records = [];

foreach (['zebra', 'walrus'] as $name)
{
	$isZebra = $name === 'zebra';
	$title   = 'Provisioned ' . $name;
	$common  = ['id' => null, 'title' => $title, 'context' => 'com_content.article', 'access' => 1, 'language' => '*'];

	$records['newsfeedParent.' . $name] = $createCategory('com_newsfeeds', ucfirst($name) . 'Feeds');
	$records['bannerParent.' . $name]   = $createCategory('com_banners', ucfirst($name) . 'Banners');

	$rows = [
		'privacyRequest' => ['#__privacy_requests', [
			'id'     => null, 'email' => $name . '@example.test', 'requested_at' => $now, 'request_type' => 'export',
			'status' => $isZebra ? 2 : 0,
		]],
		'privacyConsent' => ['#__privacy_consents', [
			'id'      => null, 'user_id' => $customerId, 'state' => $isZebra ? 0 : 1, 'created' => $now,
			'subject' => $title, 'body' => $title,
		]],
		'message'        => ['#__messages', [
			'message_id' => null, 'user_id_from' => $customerId, 'user_id_to' => $adminId, 'date_time' => $now,
			'state'      => $isZebra ? 1 : 0, 'subject' => $title, 'message' => $title,
		]],
		'newsfeed'       => ['#__newsfeeds', [
			'id'       => null, 'name' => $title, 'alias' => $name, 'link' => 'https://www.example.test/' . $name,
			'catid'    => $records['newsfeedParent.' . $name], 'published' => $isZebra ? 0 : 1,
			'language' => $isZebra ? 'en-GB' : '*', 'access' => 1, 'params' => '{}', 'metadata' => '{}', 'images' => '{}',
		]],
		'bannerClient'   => ['#__banner_clients', [
			'id' => null, 'name' => $title, 'contact' => $title, 'email' => $name . '@example.test', 'state' => $isZebra ? 0 : 1,
		]],
		// After its client
		'banner'         => ['#__banners', [
			'id'       => null, 'name' => $title, 'alias' => $name, 'catid' => $records['bannerParent.' . $name],
			'cid'      => static fn(array $records): int => $records['bannerClient.' . $name], 'state' => $isZebra ? 0 : 1,
			'language' => '*', 'params' => '{}',
		]],
		'field'          => ['#__fields', $common + [
			'name'        => $name, 'label' => $title, 'type' => 'text', 'state' => $isZebra ? 0 : 1, 'params' => '{}',
			'fieldparams' => '{}',
		]],
		'contentLanguage' => ['#__languages', [
			'lang_id' => null, 'lang_code' => $isZebra ? 'zz-ZZ' : 'ww-WW', 'title' => $title, 'title_native' => $title,
			'sef'     => $isZebra ? 'zz' : 'ww', 'published' => $isZebra ? 0 : 1, 'access' => 1,
		]],
		'fieldGroup'     => ['#__fields_groups', $common + ['state' => $isZebra ? 0 : 1, 'params' => '{}']],
	];

	foreach (['site' => 0, 'admin' => 1] as $client => $clientId)
	{
		$rows[$client . 'Module'] = ['#__modules', [
			'id'        => null, 'title' => $title, 'module' => $isZebra ? 'mod_custom' : 'mod_menu',
			'position'  => 'position-' . $name, 'published' => $isZebra ? 0 : 1, 'access' => $isZebra ? 2 : 1,
			'client_id' => $clientId, 'language' => '*', 'params' => '{}',
		]];
		$rows[$client . 'Style']  = ['#__template_styles', [
			'id'        => null, 'title' => $title, 'template' => $clientId ? 'atum' : 'cassiopeia', 'home' => '0',
			'client_id' => $clientId, 'params' => '{}',
		]];
	}

	foreach ($rows as $kind => [$table, $values])
	{
		$row = (object) array_map(static fn($value) => $value instanceof Closure ? $value($records) : $value, $values);
		$key = array_key_first($values);
		$db->insertObject($table, $row, $key);
		$records[$kind . '.' . $name] = (int) $row->$key;
	}
}

// Zebra is on the second level.
$createMenuItem = static function (string $title, string $menu, int $published, string $language, int $parent) use ($db): int {
	$item = new Menu($db);
	$item->setLocation($parent, 'last-child');

	$saved = $item->save([
		'title'     => $title,
		'alias'     => str_replace(' ', '-', strtolower($title)),
		'menutype'  => $menu,
		'type'      => 'url',
		'link'      => 'https://www.example.test/',
		'published' => $published,
		'language'  => $language,
		'client_id' => 1,
		'parent_id' => $parent,
		'access'    => 1,
		'params'    => '{}',
	]);

	if (!$saved)
	{
		throw new RuntimeException('Could not create the menu item: ' . $item->getError());
	}

	return (int) $item->id;
};

foreach (['zebra', 'walrus'] as $name)
{
	$row = (object) ['menutype' => 'admin-' . $name, 'title' => 'Provisioned ' . $name, 'client_id' => 1];
	$db->insertObject('#__menu_types', $row);
}

$parent                          = $createMenuItem('Provisioned parent', 'admin-zebra', 1, '*', 1);
$records['adminMenuItem.zebra']  = $createMenuItem('Provisioned zebra', 'admin-zebra', 0, 'en-GB', $parent);
$records['adminMenuItem.walrus'] = $createMenuItem('Provisioned walrus', 'admin-walrus', 1, '*', 1);

// ---- A site language override. Joomla's API cannot make one.
$records['siteOverride.zebra'] = 'COM_TEST_ZEBRA_SITE';
$overrides                     = JPATH_ROOT . '/language/overrides/en-GB.override.ini';

if (file_put_contents($overrides, "COM_TEST_ZEBRA_SITE=\"Zebra on the site\"\n") === false)
{
	throw new RuntimeException('Could not create the site language override.');
}

// ---- A Super User who does not accept private messages.
$locked  = new User();
$details = [
	'name'     => 'Locked Inbox',
	'username' => 'locked',
	'email'    => 'locked@example.test',
	'password' => 'End2End-Test-Passw0rd',
	'groups'   => [8],
];
$locked->bind($details);

if (!$locked->save())
{
	throw new RuntimeException('Could not create the user with the locked inbox: ' . $locked->getError());
}

$row = (object) ['user_id' => (int) $locked->id, 'cfg_name' => 'lock', 'cfg_value' => '1'];
$db->insertObject('#__messages_cfg', $row);

// ---- Tickets: categories, priorities, and the permission for registered users to file private tickets.
$ats = !ComponentHelper::isInstalled('com_ats') ? null : [
	'billing'   => $createCategory('com_ats', 'Billing'),
	'technical' => $createCategory('com_ats', 'Technical'),
];

if ($ats !== null)
{
	$asset = new Asset($db);
	$asset->loadByName('com_ats');
	$rules = json_decode((string) $asset->rules, true) ?: [];

	foreach (['core.create', 'ats.private'] as $action)
	{
		$rules[$action]['2'] = 1;
	}

	$asset->rules = json_encode($rules);

	if (!$asset->store())
	{
		throw new RuntimeException('Could not set the ticket permissions: ' . $asset->getError());
	}

	$params = ComponentHelper::getParams('com_ats');
	$params->set('ticketPriorities', 1);
	$extension = (object) ['type' => 'component', 'element' => 'com_ats', 'params' => (string) $params];
	$db->updateObject('#__extensions', $extension, ['type', 'element']);
}

// ---- Paddle Integration: a zebra and a walrus of everything, which differ in everything, and customers to be changed.
$paddle = !ComponentHelper::isInstalled('com_paddle') ? null : [];

if ($paddle !== null)
{
	$insert = static function (string $table, array $data) use ($db): int {
		$row = (object) $data;
		$db->insertObject($table, $row, 'id');

		return (int) $row->id;
	};

	// name => [name, group, blocked, activation code, registered on, last visit on]
	$users = [
		'zebra'   => ['Zebra Customer', 3, 0, '', '2025-01-10 10:00:00', '2025-06-10 10:00:00'],
		'walrus'  => ['Walrus Customer', 2, 1, 'walruscode', '2024-01-10 10:00:00', '2024-06-10 10:00:00'],
		'spare'   => ['Spare Customer', 2, 0, '', '2023-01-10 10:00:00', '2023-06-10 10:00:00'],
		'dormant' => ['Dormant Customer', 2, 1, 'dormantcode', '2023-01-10 10:00:00', '2023-06-10 10:00:00'],
	];

	foreach ($users as $key => [$name, $group, $blocked, $activation, $registered, $visited])
	{
		$user    = new User();
		$details = [
			'name' => $name, 'username' => 'paddle-' . $key, 'email' => 'paddle-' . $key . '@example.test',
			'password' => 'End2End-Test-Passw0rd', 'groups' => [$group],
		];
		$user->bind($details);

		if (!$user->save())
		{
			throw new RuntimeException('Could not create the Paddle customer: ' . $user->getError());
		}

		$paddle[$key] = ['user' => (int) $user->id];
		$row          = (object) [
			'id' => (int) $user->id, 'block' => $blocked, 'activation' => $activation, 'registerDate' => $registered,
			'lastvisitDate' => $visited,
		];
		$db->updateObject('#__users', $row, 'id');
	}

	foreach (['zebra', 'dormant'] as $key)
	{
		$insert('#__user_mfa', [
			'user_id' => $paddle[$key]['user'], 'title' => 'Test', 'method' => 'totp', 'default' => 1, 'options' => '{}',
			'created_on' => '2025-01-11 10:00:00',
		]);
	}

	// name => [product, bundle, subscription, payment, email]
	$rows = [
		'zebra'  => [
			[
				'title' => 'Zebra & Ελληνικά #1 a+b', 'slug' => 'zebra', 'image' => 'z.png', 'description' => 'striped',
				'product_url' => 'https://www.example.test/zebra', 'paddle_product_id' => 'zebra1', 'usergroups' => '3',
				'paddle_secret' => 'zebra-secret', 'price' => 50, 'period' => 'P6M', 'renewal' => 40, 'access' => 1,
				'enabled' => 1, 'ordering' => 1,
			],
			['title' => 'Zebra Bundle', 'slug' => 'zebra', 'image' => '', 'description' => 'striped', 'enabled' => 1, 'ordering' => 1],
			['state' => 'A', 'created_on' => '2026-01-10 10:00:00', 'suspends_on' => '2027-01-10 10:00:00', 'notes' => 'striped sub'],
			[
				'state' => 'C', 'notes' => 'striped payment', 'checkout_id' => 'zebra-checkout', 'payment_method' => 'card',
				'net_amount' => 50, 'tax_percent' => 24, 'tax_amount' => 12, 'gross_amount' => 62, 'coupon' => 'ZEBRA10',
				'ip' => '192.0.2.10', 'country' => 'GR', 'created' => '2026-01-10 10:00:00', 'paid' => '2026-01-10 11:00:00',
			],
			['key' => 'com_paddle.renew', 'created' => '2026-01-10 10:00:00', 'subject' => 'Striped subject', 'body' => 'striped body'],
		],
		'walrus' => [
			[
				'title' => 'Walrus Ελλ 1 a b', 'slug' => 'walrus', 'image' => '', 'description' => 'tusks',
				'paddle_product_id' => 'walrus1', 'usergroups' => '4', 'access' => 2, 'enabled' => 0, 'ordering' => 2,
			],
			['title' => 'Walrus Bundle', 'slug' => 'walrus', 'image' => '', 'description' => 'tusks', 'enabled' => 0, 'ordering' => 2],
			['state' => 'E', 'created_on' => '2024-01-10 10:00:00', 'suspends_on' => '2025-01-10 10:00:00', 'notes' => 'tusks sub'],
			[
				'state' => 'N', 'notes' => 'tusks payment', 'checkout_id' => 'walrus-checkout', 'payment_method' => 'paypal',
				'net_amount' => 25, 'gross_amount' => 25, 'coupon' => 'WALRUS', 'ip' => '198.51.100.7', 'country' => 'DE',
				'created' => '2024-01-10 10:00:00',
			],
			['key' => 'com_paddle.expired', 'created' => '2024-01-10 10:00:00', 'subject' => 'Tusks subject', 'body' => 'tusks body'],
		],
	];

	foreach ($rows as $key => [$product, $bundle, $subscription, $payment, $email])
	{
		$ids                 = $paddle[$key];
		$ids['product']      = $insert('#__paddle_products', $product);
		$ids['bundle']       = $insert('#__paddle_bundles', $bundle + ['products' => (string) $ids['product']]);
		$ids['subscription'] = $insert(
			'#__paddle_subscriptions', $subscription + ['user_id' => $ids['user'], 'product_id' => $ids['product']]
		);
		$ids['payment']      = $insert('#__paddle_payments', $payment + ['subscription_id' => $ids['subscription']]);
		$ids['email']        = $insert('#__paddle_emails', $email + [
			'subscription_id' => $ids['subscription'], 'email' => 'paddle-' . $key . '@example.test',
		]);
		$paddle[$key]        = $ids;
	}

	$paddle['spare']['email'] = $insert('#__paddle_emails', [
		'subscription_id' => $paddle['zebra']['subscription'], 'key' => 'com_paddle.spare', 'created' => '2020-01-10 10:00:00',
		'email' => 'spare@example.test', 'subject' => 'Spare', 'body' => 'spare',
	]);
}

echo json_encode([
	'url'           => 'http://web',
	'token'         => $token,
	'joomla'        => JVERSION,
	'adminId'       => $adminId,
	'customerId'    => $customerId,
	'lockedId'      => (int) $locked->id,
	'records'       => $records,
	'atsCategories' => $ats,
	'paddle'        => $paddle,
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
