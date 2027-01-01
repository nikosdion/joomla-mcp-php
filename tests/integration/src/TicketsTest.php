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
 * Akeeba Ticket System: listing, searching, filtering and sorting tickets.
 *
 * Two tickets differ in everything. "zebra" is in Billing, by the customer, of high priority, and open. "walrus" is in
 * Technical, by the Super User, of normal priority, and closed. Zebra was created first, but changed last.
 */
final class TicketsTest extends IntegrationTestCase
{
	private const LIST = 'tickets_tickets_list';

	/** What only the zebra's post has. The walrus' post has what each becomes when its special character is lost. */
	private const TEXTS = [
		// No ampersand: ATS cannot find one in a post. The title search has one.
		'plain words'      => 'out of memory',
		'hash'             => 'issue #42 again',
		'plus'             => 'a+b equals',
		'percent'          => '100% sure',
		'percent encoding' => 'path%20name',
		'equals'           => 'x=1, y=2',
		'Greek'            => 'εξαντλήθηκε η μνήμη',
	];

	/** @var array<string, int>|null */
	private static ?array $tickets = null;

	protected function setUp(): void
	{
		if (self::$site->atsCategories === null)
		{
			$this->markTestSkipped('Akeeba Ticket System is not installed on the test site.');
		}

		self::$tickets ??= $this->createTickets();
	}

	public static function tearDownAfterClass(): void
	{
		self::$tickets = null;

		parent::tearDownAfterClass();
	}

	private function createTickets(): array
	{
		$categories = self::$site->atsCategories;
		$zebra      = (int) self::call('tickets_tickets_create', [
			'catid'        => $categories->billing,
			'title'        => 'Zebra & Ελληνικά ' . self::$unique,
			'content_html' => '<p>' . implode('</p><p>', self::TEXTS) . '</p>',
			'public'       => 0,
			'priority'     => 0,
			'created_by'   => self::$site->customerId,
		])->data->id;
		// ATS decides the dates, to the second, and the tests sort by them.
		sleep(1);
		$walrus     = (int) self::call('tickets_tickets_create', [
			'catid'        => $categories->technical,
			'title'        => 'Walrus ' . self::$unique,
			'content_html' => '<p>memory of out</p><p>issue</p><p>a b equals</p><p>100 sure</p>'
				. '<p>path name</p><p>x 1, y 2</p><p>μνήμη</p>',
			'public'       => 0,
			'priority'     => 5,
			'created_by'   => self::$site->adminId,
		])->data->id;

		self::call('tickets_tickets_update', ['id' => $walrus, 'status' => 'C']);
		sleep(1);
		// Only a new post changes a ticket's modification date.
		self::call('tickets_posts_create', [
			'ticketId' => $zebra, 'content_html' => '<p>Reply</p>', 'created_by' => self::$site->customerId,
		]);

		return ['zebra' => $zebra, 'walrus' => $walrus];
	}

	private function assertFindsOnlyTheZebra(array $arguments, string $tool = self::LIST): void
	{
		$ids = self::listIds($tool, $arguments);

		$this->assertNotContains((string) self::$tickets['walrus'], $ids, 'A ticket which does not match is in the result.');
		$this->assertContains((string) self::$tickets['zebra'], $ids, 'The ticket which matches is not in the result.');
	}

	public function testListsBothTickets(): void
	{
		$ids = self::listIds(self::LIST);

		$this->assertContains((string) self::$tickets['zebra'], $ids);
		$this->assertContains((string) self::$tickets['walrus'], $ids);
	}

	public static function texts(): array
	{
		return array_map(static fn(string $text): array => [$text], self::TEXTS);
	}

	#[DataProvider('texts')]
	public function testSearchesTheTextOfPosts(string $text): void
	{
		$this->assertFindsOnlyTheZebra(['filterSearch' => 'body:' . $text]);
	}

	public static function searches(): array
	{
		return [
			'title'            => [static fn(): string => 'Zebra & Ελληνικά ' . self::$unique],
			'title: prefix'    => [static fn(): string => 'title:Zebra & Ελληνικά ' . self::$unique],
			'category: prefix' => [static fn(): string => 'category:Billing'],
			'id: prefix'       => [static fn(): string => 'id:' . self::$tickets['zebra']],
		];
	}

	#[DataProvider('searches')]
	public function testSearches(\Closure $search): void
	{
		$this->assertFindsOnlyTheZebra(['filterSearch' => $search()]);
	}

	public static function filters(): array
	{
		return [
			'filterCategory' => ['filterCategory', static fn(): int => self::$site->atsCategories->billing],
			'filterStatus'   => ['filterStatus', static fn(): string => 'O'],
			'filterUser'     => ['filterUser', static fn(): int => self::$site->customerId],
			'filterPriority' => ['filterPriority', static fn(): int => 0],
		];
	}

	#[DataProvider('filters')]
	public function testFilters(string $option, \Closure $value): void
	{
		$this->assertFindsOnlyTheZebra([$option => $value()]);
	}

	#[DataProvider('filters')]
	public function testFiltersTogetherWithATextSearch(string $option, \Closure $value): void
	{
		// Both tickets' posts have this.
		$both = self::listIds(self::LIST, ['filterSearch' => 'body:equals']);
		$this->assertContains((string) self::$tickets['zebra'], $both);
		$this->assertContains((string) self::$tickets['walrus'], $both);

		$this->assertFindsOnlyTheZebra(['filterSearch' => 'body:equals', $option => $value()]);
	}

	public function testOpenTickets(): void
	{
		$this->assertFindsOnlyTheZebra([], 'tickets_tickets_open');
	}

	#[DataProvider('texts')]
	public function testSearchesTheTextOfOpenTickets(string $text): void
	{
		$this->assertFindsOnlyTheZebra(['filterSearch' => 'body:' . $text], 'tickets_tickets_open');
	}

	public static function sorting(): array
	{
		return [
			'id'          => ['id', ['zebra', 'walrus']],
			'title'       => ['title', ['walrus', 'zebra']],
			'status'      => ['status', ['zebra', 'walrus']],
			'priority'    => ['priority', ['zebra', 'walrus']],
			'catid'       => ['catid', ['zebra', 'walrus']],
			'created_by'  => ['created_by', null],
			'created_on'  => ['created_on', ['zebra', 'walrus']],
			'modified_on' => ['modified_on', ['walrus', 'zebra']],
		];
	}

	#[DataProvider('sorting')]
	public function testSorting(string $column, ?array $ascending): void
	{
		$order = static fn(string $direction): array => array_values(array_intersect(
			self::listIds(self::LIST, ['orderBy' => $column, 'orderDirection' => $direction]),
			array_map('strval', self::$tickets)
		));

		$ascending ??= self::$site->customerId < self::$site->adminId ? ['zebra', 'walrus'] : ['walrus', 'zebra'];
		$expected    = array_map(static fn(string $name): string => (string) self::$tickets[$name], $ascending);

		$this->assertSame($expected, $order('ASC'));
		$this->assertSame(array_reverse($expected), $order('DESC'));
	}

	public function testEverySortColumnIsTested(): void
	{
		$schema  = self::$mcp->listTools()[self::LIST]->inputSchema->properties->orderBy;
		$columns = $schema->enum ?? $schema->anyOf[0]->enum;

		$this->assertEqualsCanonicalizing(array_keys(self::sorting()), array_values(array_filter($columns)));
	}

	public function testCategories(): void
	{
		$billing   = (string) self::$site->atsCategories->billing;
		$technical = (string) self::$site->atsCategories->technical;

		$this->assertEqualsCanonicalizing([$billing, $technical], self::listIds('tickets_categories_list'));
		$this->assertSame([$billing], self::listIds('tickets_categories_list', ['filterSearch' => 'Billing']));
	}

	public function testPostsNotesAndAttachments(): void
	{
		$zebra = self::$tickets['zebra'];
		$posts = self::call('tickets_posts_list_for_ticket', ['ticketId' => $zebra])->data;

		$this->assertCount(2, $posts);
		$this->assertContains((string) $posts[0]->id, self::listIds('tickets_posts_list'));

		self::call('tickets_notes_create', ['ticketId' => $zebra, 'note_html' => '<p>Note</p>']);
		$this->assertCount(1, self::call('tickets_notes_list_for_ticket', ['ticketId' => $zebra])->data);

		$this->assertSame([], self::call('tickets_attachments_list_for_post', ['postId' => (int) $posts[0]->id])->data);
		$this->assertSame([], self::call('tickets_attachments_list')->data);
	}

	public function testAuthorAndEditorOfATicket(): void
	{
		$customer = self::$site->customerId;
		$admin    = self::$site->adminId;
		$read     = static fn(int $id): array => array_map('intval', array_intersect_key(
			(array) self::call('tickets_tickets_read', ['id' => $id])->data->attributes,
			['created_by' => 0, 'modified_by' => 0]
		));

		$id = (int) self::call('tickets_tickets_create', [
			'catid'      => self::$site->atsCategories->billing, 'title' => 'Author ' . self::$unique,
			'public'     => 0, 'priority' => 5, 'content_html' => '<p>Text</p>',
			'created_by' => $customer, 'modified_by' => $admin,
		])->data->id;
		$this->afterwards('tickets_tickets_delete', ['id' => $id]);
		$this->assertEquals(['created_by' => $customer, 'modified_by' => $admin], $read($id));

		self::call('tickets_tickets_update', ['id' => $id, 'created_by' => $admin, 'modified_by' => $customer]);
		$this->assertEquals(['created_by' => $admin, 'modified_by' => $customer], $read($id));
	}

	/**
	 * ATS decides the dates of a ticket, and drops those it is sent.
	 */
	public function testOffersNoDatesForTickets(): void
	{
		foreach (['tickets_tickets_create', 'tickets_tickets_update'] as $tool)
		{
			$options = array_keys((array) self::$mcp->listTools()[$tool]->inputSchema->properties);

			$this->assertSame([], array_values(array_intersect(['created', 'modified'], $options)), $tool);
		}
	}

	/**
	 * A new list tool, or a new option of one, needs a test here.
	 */
	public function testEveryListAndFilterIsTested(): void
	{
		$options = [];

		foreach (self::$mcp->listTools() as $name => $tool)
		{
			if (preg_match('/^tickets_.*_(list|open|list_for_[a-z]+)$/', $name))
			{
				$options[$name] = array_values(
					preg_grep('/^(filter|order)/', array_keys((array) ($tool->inputSchema->properties ?? [])))
				);
			}
		}

		ksort($options);

		$this->assertSame([
			'tickets_attachments_list'          => [],
			'tickets_attachments_list_for_post' => [],
			'tickets_categories_list'           => ['filterSearch'],
			'tickets_notes_list_for_ticket'     => [],
			'tickets_posts_list'                => [],
			'tickets_posts_list_for_ticket'     => [],
			'tickets_tickets_list'              => [
				'filterSearch', 'filterCategory', 'filterStatus', 'filterUser', 'filterPriority', 'orderBy', 'orderDirection',
			],
			'tickets_tickets_open'              => ['filterSearch', 'filterCategory', 'filterUser', 'filterPriority'],
		], $options);
	}
}
