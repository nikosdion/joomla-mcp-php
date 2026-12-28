<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2025 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Tests\Unit\Server\Tickets;

use Dionysopoulos\Mcp4Joomla\Server\Tickets\Tickets;
use Dionysopoulos\Mcp4Joomla\Tests\Unit\Stubs\TestContainerTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TicketsTest extends TestCase
{
	use TestContainerTrait;

	private Tickets $tickets;

	protected function setUp(): void
	{
		$this->setUpTestContainer();
		$this->tickets = new Tickets();
	}

	protected function tearDown(): void
	{
		$this->tearDownTestContainer();
	}

	public function testListTickets(): void
	{
		$body = json_encode([
			'data' => [
				['type' => 'tickets', 'id' => '1', 'attributes' => ['title' => 'Test ticket']],
			],
		]);

		$this->mockHttp
			->expects($this->once())
			->method('get')
			->with($this->callback(fn($url) => str_contains((string) $url, 'v1/ats/tickets')))
			->willReturn(createJoomlaResponse(200, $body));

		$result = $this->tickets->listTickets();

		$this->assertIsObject($result);
		$this->assertCount(1, $result->data);
		$this->assertSame('tickets', $result->data[0]->type);
	}

	public function testListTicketsWithFilters(): void
	{
		$body = json_encode(['data' => []]);

		$this->mockHttp
			->expects($this->once())
			->method('get')
			->with($this->callback(fn($url) => str_contains((string) $url, 'filter[search]=test')))
			->willReturn(createJoomlaResponse(200, $body));

		$result = $this->tickets->listTickets(filterSearch: 'test', pageLimit: 10, pageOffset: 0);

		$this->assertIsObject($result);
		$this->assertIsArray($result->data);
	}

	public function testReadTicket(): void
	{
		$body = json_encode([
			'data' => ['type' => 'tickets', 'id' => '42', 'attributes' => ['title' => 'My ticket']],
		]);

		$this->mockHttp
			->expects($this->once())
			->method('get')
			->with($this->callback(fn($url) => str_contains((string) $url, 'v1/ats/tickets/42')))
			->willReturn(createJoomlaResponse(200, $body));

		$result = $this->tickets->readTicket(42);

		$this->assertIsObject($result);
		$this->assertSame('tickets', $result->data->type);
	}

	public function testReadTicketWithIncludePosts(): void
	{
		$body = json_encode([
			'data' => ['type' => 'tickets', 'id' => '42', 'attributes' => ['title' => 'My ticket']],
		]);

		$this->mockHttp
			->expects($this->once())
			->method('get')
			->with($this->callback(
				fn($url) => str_contains((string) $url, 'v1/ats/tickets/42')
					&& str_contains((string) $url, 'include=posts')
			))
			->willReturn(createJoomlaResponse(200, $body));

		$result = $this->tickets->readTicket(42, includePosts: true);

		$this->assertIsObject($result);
	}

	public function testCreateTicket(): void
	{
		$body = json_encode([
			'data' => ['type' => 'tickets', 'id' => '99', 'attributes' => ['title' => 'New ticket']],
		]);

		$this->mockHttp
			->expects($this->once())
			->method('post')
			->with(
				$this->callback(fn($url) => str_contains((string) $url, 'v1/ats/tickets')),
				$this->callback(function ($payload) {
					$data = json_decode($payload, true);
					return $data['catid'] === 5
						&& $data['title'] === 'New ticket'
						&& $data['content_html'] === '<p>Hello</p>'
						&& !array_key_exists('priority', $data)
						&& !array_key_exists('public', $data);
				}),
				$this->anything()
			)
			->willReturn(createJoomlaResponse(201, $body));

		$result = $this->tickets->createTicket(5, 'New ticket', '<p>Hello</p>');

		$this->assertIsObject($result);
		$this->assertSame('tickets', $result->data->type);
	}

	public function testCreateTicketWithOptionalFields(): void
	{
		$body = json_encode([
			'data' => ['type' => 'tickets', 'id' => '100', 'attributes' => ['title' => 'Priority ticket']],
		]);

		$this->mockHttp
			->expects($this->once())
			->method('post')
			->with(
				$this->anything(),
				$this->callback(function ($payload) {
					$data = json_decode($payload, true);
					return $data['priority'] === 10 && $data['public'] === 1;
				}),
				$this->anything()
			)
			->willReturn(createJoomlaResponse(201, $body));

		$result = $this->tickets->createTicket(5, 'Priority ticket', '<p>Body</p>', priority: 10, public: 1);

		$this->assertIsObject($result);
	}

	public function testUpdateTicket(): void
	{
		$readBody = json_encode([
			'data' => ['type' => 'tickets', 'id' => '42', 'attributes' => ['title' => 'Old Title', 'status' => 'O']],
		]);

		$updateBody = json_encode([
			'data' => ['type' => 'tickets', 'id' => '42', 'attributes' => ['title' => 'Updated', 'status' => 'C']],
		]);

		$this->mockHttp
			->expects($this->once())
			->method('get')
			->with($this->callback(fn($url) => str_contains((string) $url, 'v1/ats/tickets/42')))
			->willReturn(createJoomlaResponse(200, $readBody));

		$this->mockHttp
			->expects($this->once())
			->method('patch')
			->with(
				$this->callback(fn($url) => str_contains((string) $url, 'v1/ats/tickets/42')),
				$this->callback(function ($payload) {
					$data = json_decode($payload, true);
					return $data['title'] === 'Updated' && $data['status'] === 'C';
				}),
				$this->anything()
			)
			->willReturn(createJoomlaResponse(200, $updateBody));

		$result = $this->tickets->updateTicket(42, title: 'Updated', status: 'C');

		$this->assertIsObject($result);
	}

	public function testUpdateTicketExcludesNullFields(): void
	{
		$readBody = json_encode([
			'data' => ['type' => 'tickets', 'id' => '42', 'attributes' => ['title' => 'Existing Title', 'status' => 'O']],
		]);

		$updateBody = json_encode([
			'data' => ['type' => 'tickets', 'id' => '42', 'attributes' => ['status' => 'P']],
		]);

		$this->mockHttp
			->expects($this->once())
			->method('get')
			->willReturn(createJoomlaResponse(200, $readBody));

		$this->mockHttp
			->expects($this->once())
			->method('patch')
			->with(
				$this->anything(),
				$this->callback(function ($payload) {
					$data = json_decode($payload, true);
					return $data['status'] === 'P' && !array_key_exists('title', $data);
				}),
				$this->anything()
			)
			->willReturn(createJoomlaResponse(200, $updateBody));

		$result = $this->tickets->updateTicket(42, status: 'P');

		$this->assertIsObject($result);
	}

	public function testUpdateTicketPreservesExistingComFields(): void
	{
		$readBody = json_encode([
			'data' => [
				'type'       => 'tickets',
				'id'         => '42',
				'attributes' => [
					'title'      => 'Old Title',
					'status'     => 'O',
					'com_fields' => [
						['id' => 1, 'name' => 'order_id', 'value' => '1234', 'rawvalue' => '1234'],
						['id' => 2, 'name' => 'product', 'value' => 'Akeeba Backup', 'rawvalue' => 'Akeeba Backup'],
					],
				],
			],
		]);

		$updateBody = json_encode([
			'data' => ['type' => 'tickets', 'id' => '42', 'attributes' => ['status' => 'C']],
		]);

		$this->mockHttp
			->expects($this->once())
			->method('get')
			->willReturn(createJoomlaResponse(200, $readBody));

		$this->mockHttp
			->expects($this->once())
			->method('patch')
			->with(
				$this->anything(),
				$this->callback(function ($payload) {
					$data = json_decode($payload, true);
					return $data['status'] === 'C'
						&& isset($data['com_fields'])
						&& $data['com_fields']['order_id'] === '1234'
						&& $data['com_fields']['product'] === 'Akeeba Backup';
				}),
				$this->anything()
			)
			->willReturn(createJoomlaResponse(200, $updateBody));

		$result = $this->tickets->updateTicket(42, status: 'C');

		$this->assertIsObject($result);
	}

	public function testUpdateTicketMergesProvidedComFields(): void
	{
		$readBody = json_encode([
			'data' => [
				'type'       => 'tickets',
				'id'         => '42',
				'attributes' => [
					'title'      => 'Old Title',
					'status'     => 'O',
					'com_fields' => [
						['id' => 1, 'name' => 'order_id', 'value' => '1234', 'rawvalue' => '1234'],
						['id' => 2, 'name' => 'product', 'value' => 'Akeeba Backup', 'rawvalue' => 'Akeeba Backup'],
					],
				],
			],
		]);

		$updateBody = json_encode([
			'data' => ['type' => 'tickets', 'id' => '42', 'attributes' => ['status' => 'C']],
		]);

		$this->mockHttp
			->expects($this->once())
			->method('get')
			->willReturn(createJoomlaResponse(200, $readBody));

		$this->mockHttp
			->expects($this->once())
			->method('patch')
			->with(
				$this->anything(),
				$this->callback(function ($payload) {
					$data = json_decode($payload, true);
					return $data['status'] === 'C'
						&& $data['com_fields']['order_id'] === '9999'
						&& $data['com_fields']['product'] === 'Akeeba Backup';
				}),
				$this->anything()
			)
			->willReturn(createJoomlaResponse(200, $updateBody));

		$result = $this->tickets->updateTicket(42, status: 'C', com_fields: ['order_id' => '9999']);

		$this->assertIsObject($result);
	}

	public function testUpdateTicketWithNoExistingComFields(): void
	{
		$readBody = json_encode([
			'data' => ['type' => 'tickets', 'id' => '42', 'attributes' => ['title' => 'Old Title', 'status' => 'O']],
		]);

		$updateBody = json_encode([
			'data' => ['type' => 'tickets', 'id' => '42', 'attributes' => ['status' => 'C']],
		]);

		$this->mockHttp
			->expects($this->once())
			->method('get')
			->willReturn(createJoomlaResponse(200, $readBody));

		$this->mockHttp
			->expects($this->once())
			->method('patch')
			->with(
				$this->anything(),
				$this->callback(function ($payload) {
					$data = json_decode($payload, true);
					return $data['status'] === 'C' && !array_key_exists('com_fields', $data);
				}),
				$this->anything()
			)
			->willReturn(createJoomlaResponse(200, $updateBody));

		$result = $this->tickets->updateTicket(42, status: 'C');

		$this->assertIsObject($result);
	}

	public function testDeleteTicket(): void
	{
		$this->mockHttp
			->expects($this->once())
			->method('delete')
			->with($this->callback(fn($url) => str_contains((string) $url, 'v1/ats/tickets/42')))
			->willReturn(createJoomlaResponse(204));

		$result = $this->tickets->deleteTicket(42);

		$this->assertTrue($result);
	}

	/**
	 * ATS ignores the filters and sort columns it does not know, so the names we send must be its own.
	 */
	public function testListTicketsSendsTheFilterNamesOfATS(): void
	{
		$query = $this->captureListQuery(
			fn() => $this->tickets->listTickets(
				filterSearch: 'body:out of memory', filterCategory: 13, filterStatus: 'P', filterUser: 42,
				filterPriority: 5
			)
		);

		$this->assertSame(
			[
				'filter' => [
					'search' => 'body:out of memory', 'category' => '13', 'status' => 'P', 'author' => '42',
					'priority' => '5',
				],
			],
			$query
		);
	}

	public static function orderByProvider(): array
	{
		return [
			'created_on'  => ['created_on', 'created'],
			'modified_on' => ['modified_on', 'modified'],
			'title'       => ['title', 'title'],
			'created_by'  => ['created_by', 'created_by'],
		];
	}

	#[DataProvider('orderByProvider')]
	public function testListTicketsSendsTheSortColumnsOfATS(string $orderBy, string $expected): void
	{
		$query = $this->captureListQuery(
			fn() => $this->tickets->listTickets(orderBy: $orderBy, orderDirection: 'ASC')
		);

		$this->assertSame(['list' => ['ordering' => $expected, 'direction' => 'ASC']], $query);
	}

	public function testListOpenTicketsSendsTheFilterNamesOfATS(): void
	{
		$query = $this->captureListQuery(
			fn() => $this->tickets->listOpenTickets(filterSearch: 'body:x', filterCategory: 13, filterUser: 42)
		);

		$this->assertSame(
			[
				'filter' => ['search' => 'body:x', 'category' => '13', 'status' => 'O', 'author' => '42'],
				'list'   => ['ordering' => 'modified', 'direction' => 'DESC'],
			],
			$query
		);
	}

	/**
	 * Runs a tool which lists tickets, and returns the query string parameters as Joomla would receive them.
	 */
	private function captureListQuery(callable $tool): array
	{
		$sent = '';

		$this->mockHttp
			->expects($this->once())
			->method('get')
			->with($this->callback(function ($url) use (&$sent) {
				$sent = (string) $url;

				return true;
			}))
			->willReturn(createJoomlaResponse(200, json_encode(['data' => []])));

		$tool();

		parse_str((string) parse_url($sent, PHP_URL_QUERY), $query);

		return $query;
	}
}
