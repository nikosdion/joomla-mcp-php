<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

/**
 * Prepares the throwaway site for the integration tests. docker/run.sh runs this inside the site's php container.
 *
 * It only makes what our own tools cannot: an API token, a user registered in the past, ticket categories, and the kinds
 * of records listed below. The tests create everything else through the MCP server.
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

echo json_encode([
	'url'           => 'http://web',
	'token'         => $token,
	'joomla'        => JVERSION,
	'adminId'       => $adminId,
	'customerId'    => $customerId,
	'lockedId'      => (int) $locked->id,
	'records'       => $records,
	'atsCategories' => $ats,
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
