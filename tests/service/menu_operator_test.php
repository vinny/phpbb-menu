<?php
/**
*
* Header Menu extension for the phpBB Forum Software package.
*
* @copyright (c) 2026 Vinny
* @license GNU General Public License, version 2 (GPL-2.0)
*
*/

namespace vinny\menu\tests\service;

if (!function_exists('utf8_encode_ucr'))
{
	function utf8_encode_ucr($text)
	{
		return preg_replace_callback('/[\xF0-\xF4].../', function($m) {
			return '&#x' . dechex(mb_ord($m[0], 'UTF-8')) . ';';
		}, $text);
	}
}

/**
 * Unit Test for Menu Operator Service
 */
class menu_operator_test extends \PHPUnit\Framework\TestCase
{
	/** @var \PHPUnit\Framework\MockObject\MockObject|\phpbb\db\driver\driver_interface */
	protected $db;

	/** @var \PHPUnit\Framework\MockObject\MockObject|\phpbb\user */
	protected $user;

	/** @var \PHPUnit\Framework\MockObject\MockObject|\phpbb\cache\driver\driver_interface */
	protected $cache;

	/** @var \PHPUnit\Framework\MockObject\MockObject|\phpbb\group\helper */
	protected $group_helper;

	/** @var \vinny\menu\service\menu_operator */
	protected $operator;

	protected function setUp(): void
	{
		$this->db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$this->user = $this->createMock(\phpbb\user::class);
		$this->cache = $this->createMock(\phpbb\cache\driver\driver_interface::class);
		$this->group_helper = $this->createMock(\phpbb\group\helper::class);

		$this->operator = new \vinny\menu\service\menu_operator(
			$this->db,
			'phpbb_vinny_menu_items',
			$this->user,
			'./',
			$this->cache,
			$this->group_helper
		);
	}

	public function test_get_item()
	{
		$expected = [
			'item_id'      => 1,
			'item_name'    => 'Home',
			'item_url'     => 'index.php',
			'item_icon'    => 'fa-home',
			'item_enabled' => 1,
		];

		$this->db->expects($this->once())
			->method('sql_query')
			->willReturn('result_handle');

		$this->db->expects($this->once())
			->method('sql_fetchrow')
			->with('result_handle')
			->willReturn($expected);

		$this->db->expects($this->once())
			->method('sql_freeresult')
			->with('result_handle');

		$result = $this->operator->get_item(1);
		$this->assertEquals($expected, $result);
	}

	public function test_get_all_items()
	{
		$items = [
			['item_id' => 1, 'item_name' => 'Home', 'item_order' => 1],
			['item_id' => 2, 'item_name' => 'Rules', 'item_order' => 2],
		];

		$this->db->expects($this->once())
			->method('sql_query')
			->willReturn('result_handle');

		$this->db->expects($this->atLeastOnce())
			->method('sql_fetchrow')
			->willReturnOnConsecutiveCalls($items[0], $items[1], false);

		$result = $this->operator->get_all_items();
		$this->assertCount(2, $result);
		$this->assertEquals('Home', $result[0]['item_name']);
		$this->assertEquals('Rules', $result[1]['item_name']);
	}

	public function test_has_children_returns_true()
	{
		$this->db->expects($this->once())
			->method('sql_query_limit')
			->willReturn('result_handle');

		$this->db->expects($this->once())
			->method('sql_fetchrow')
			->with('result_handle')
			->willReturn(['item_id' => 2]);

		$this->assertTrue($this->operator->has_children(1));
	}

	public function test_has_children_returns_false()
	{
		$this->db->expects($this->once())
			->method('sql_query_limit')
			->willReturn('result_handle');

		$this->db->expects($this->once())
			->method('sql_fetchrow')
			->with('result_handle')
			->willReturn(false);

		$this->assertFalse($this->operator->has_children(1));
	}

	public function test_toggle_enabled()
	{
		$existing_item = [
			'item_id'      => 5,
			'item_enabled' => 1,
		];

		$this->db->expects($this->exactly(2))
			->method('sql_query')
			->willReturn('result_handle');

		$this->db->expects($this->once())
			->method('sql_fetchrow')
			->with('result_handle')
			->willReturn($existing_item);

		$new_state = $this->operator->toggle_enabled(5);
		$this->assertEquals(0, $new_state);
	}

	public function test_get_user_group_ids()
	{
		$this->db->expects($this->once())
			->method('sql_query')
			->willReturn('result_handle');

		$this->db->expects($this->atLeastOnce())
			->method('sql_fetchrow')
			->willReturnOnConsecutiveCalls(['group_id' => 2], ['group_id' => 4], false);

		$groups = $this->operator->get_user_group_ids(5);
		$this->assertEquals([2, 4], $groups);
	}

	public function test_get_all_groups()
	{
		$raw_groups = [
			['group_id' => 1, 'group_name' => 'GUESTS', 'group_type' => 3],
			['group_id' => 2, 'group_name' => 'REGISTERED', 'group_type' => 3],
		];

		$this->db->expects($this->once())
			->method('sql_query')
			->willReturn('result_handle');

		$this->db->expects($this->atLeastOnce())
			->method('sql_fetchrow')
			->willReturnOnConsecutiveCalls($raw_groups[0], $raw_groups[1], false);

		$result = $this->operator->get_all_groups('2');
		$this->assertCount(2, $result);
		$this->assertTrue($result[1]['selected']);
	}

	public function test_get_item_level_and_subtree_height()
	{
		$items = [
			1 => ['item_id' => 1, 'parent_id' => 0],
			2 => ['item_id' => 2, 'parent_id' => 1],
			3 => ['item_id' => 3, 'parent_id' => 2],
		];

		$this->assertEquals(1, $this->operator->get_item_level(1, $items));
		$this->assertEquals(2, $this->operator->get_item_level(2, $items));
		$this->assertEquals(3, $this->operator->get_item_level(3, $items));

		$this->assertEquals(2, $this->operator->get_subtree_height(1, $items));
		$this->assertEquals(1, $this->operator->get_subtree_height(2, $items));
		$this->assertEquals(0, $this->operator->get_subtree_height(3, $items));
	}

	public function test_is_item_hidden()
	{
		// 1. Hide for Registered (2). Regular User (Primary 2) -> HIDDEN
		$this->assertTrue($this->operator->is_item_hidden([2], 2, [2], [2, 3]));

		// 2. Hide for Registered (2). Administrator (Primary 5, groups [2, 4, 5]) -> VISIBLE
		$this->assertFalse($this->operator->is_item_hidden([2, 4, 5], 5, [2], [2, 3]));

		// 3. Hide for Global Moderators (4). Administrator (Primary 5, groups [2, 4, 5]) -> VISIBLE
		$this->assertFalse($this->operator->is_item_hidden([2, 4, 5], 5, [4], [2, 3]));

		// 4. Hide for Global Moderators (4). Global Moderator (Primary 4, groups [2, 4]) -> HIDDEN
		$this->assertTrue($this->operator->is_item_hidden([2, 4], 4, [4], [2, 3]));

		// 5. Hide for Administrators (5). Administrator (Primary 5, groups [2, 4, 5]) -> HIDDEN
		$this->assertTrue($this->operator->is_item_hidden([2, 4, 5], 5, [5], [2, 3]));

		// 6. Hide for Guests (1). Guest user (Primary 1, groups [1]) -> HIDDEN
		$this->assertTrue($this->operator->is_item_hidden([1], 1, [1], [2, 3]));

		// 7. Hide for Guests (1). Registered user (Primary 2, groups [2]) -> VISIBLE
		$this->assertFalse($this->operator->is_item_hidden([2], 2, [1], [2, 3]));
	}

	public function test_get_display_url()
	{
		$this->assertEquals('#', $this->operator->get_display_url('#'));
		$this->assertEquals('', $this->operator->get_display_url(''));
		$this->assertEquals('https://example.com/test', $this->operator->get_display_url('https://example.com/test'));
		$this->assertEquals('//example.com/cdn', $this->operator->get_display_url('//example.com/cdn'));
		$this->assertEquals('mailto:test@example.com', $this->operator->get_display_url('mailto:test@example.com'));
	}

	public function test_save_item_encodes_emojis()
	{
		$this->db->expects($this->once())
			->method('sql_build_array')
			->with('UPDATE', $this->callback(function($sql_ary) {
				return strpos($sql_ary['item_name'], '&#') !== false;
			}))
			->willReturn("item_name = 'test'");

		$this->db->expects($this->once())
			->method('sql_query');

		$data = [
			'parent_id'   => 0,
			'item_name'   => 'Party 🎉',
			'item_url'    => 'index.php',
			'item_icon'   => '',
			'item_target' => '_self',
			'item_enabled'=> 1,
			'item_desc'   => '',
		];

		$result = $this->operator->save_item($data, 1);
		$this->assertEquals(1, $result);
	}

	public function test_purge_cache()
	{
		$destroyed = [];
		$this->cache->expects($this->exactly(2))
			->method('destroy')
			->willReturnCallback(function($key) use (&$destroyed) {
				$destroyed[] = $key;
			});

		$this->operator->purge_cache();
		$this->assertEquals(['_vinny_menu_items', '_vinny_menu_reg_groups'], $destroyed);
	}

	public function test_get_visible_menu_tree_uses_cache()
	{
		$cached_items = [
			[
				'item_id'          => 1,
				'parent_id'        => 0,
				'item_name'        => 'Cached Item',
				'item_url'         => 'https://example.com',
				'item_icon'        => 'fa-star',
				'item_target'      => '_self',
				'item_enabled'     => 1,
				'item_hide_groups' => '',
				'item_desc'        => '',
			],
		];

		$this->cache->expects($this->once())
			->method('get')
			->with('_vinny_menu_items')
			->willReturn($cached_items);

		// Database must never be queried when cache is valid
		$this->db->expects($this->never())
			->method('sql_query');

		$tree = $this->operator->get_visible_menu_tree();
		$this->assertCount(1, $tree);
		$this->assertEquals('Cached Item', $tree[0]['item_name']);
		$this->assertEquals('https://example.com', $tree[0]['formatted_url']);
	}

	public function test_get_visible_menu_tree_bypasses_groups_for_guests()
	{
		$cached_items = [
			[
				'item_id'          => 1,
				'parent_id'        => 0,
				'item_name'        => 'Guests Item',
				'item_url'         => 'https://example.com',
				'item_icon'        => '',
				'item_target'      => '_self',
				'item_enabled'     => 1,
				'item_hide_groups' => '2', // Hidden from Registered
				'item_desc'        => '',
			],
		];

		$this->cache->expects($this->exactly(2))
			->method('get')
			->willReturnCallback(function($key) use ($cached_items) {
				if ($key === '_vinny_menu_items')
				{
					return $cached_items;
				}
				if ($key === '_vinny_menu_reg_groups')
				{
					return [2, 3];
				}
				return false;
			});

		// Guest user
		$this->user->data = [
			'user_id'  => 1,
			'group_id' => 1,
			'is_bot'   => false,
		];

		// USER_GROUP_TABLE query must NOT be executed for guests
		$this->db->expects($this->never())
			->method('sql_query');

		$tree = $this->operator->get_visible_menu_tree();
		$this->assertCount(1, $tree);
		$this->assertEquals('Guests Item', $tree[0]['item_name']);
	}

	public function test_get_user_group_ids_queries_db_with_cache_ttl()
	{
		$this->db->expects($this->once())
			->method('sql_query')
			->with($this->stringContains('SELECT group_id FROM'), 3600)
			->willReturn('result_handle');

		$this->db->expects($this->atLeastOnce())
			->method('sql_fetchrow')
			->with('result_handle')
			->willReturnOnConsecutiveCalls(['group_id' => 2], ['group_id' => 5], false);

		$this->db->expects($this->once())
			->method('sql_freeresult')
			->with('result_handle');

		$groups = $this->operator->get_user_group_ids(10);
		$this->assertEquals([2, 5], $groups);
	}

	public function test_get_all_groups_uses_group_helper()
	{
		$this->db->expects($this->once())
			->method('sql_query')
			->willReturn('result_handle');

		$this->db->expects($this->atLeastOnce())
			->method('sql_fetchrow')
			->with('result_handle')
			->willReturnOnConsecutiveCalls(
				['group_id' => 2, 'group_name' => 'REGISTERED', 'group_type' => 3],
				['group_id' => 4, 'group_name' => 'GLOBAL_MODERATORS', 'group_type' => 3],
				false
			);

		$this->db->expects($this->once())
			->method('sql_freeresult')
			->with('result_handle');

		$this->group_helper->expects($this->exactly(2))
			->method('get_name')
			->willReturnCallback(function($group_name) {
				return 'Translated ' . $group_name;
			});

		$groups = $this->operator->get_all_groups('2');
		$this->assertCount(2, $groups);
		$this->assertEquals('Translated REGISTERED', $groups[0]['group_name']);
		$this->assertTrue($groups[0]['selected']);
		$this->assertEquals('Translated GLOBAL_MODERATORS', $groups[1]['group_name']);
		$this->assertFalse($groups[1]['selected']);
	}

	public function test_save_item_truncates_many_emojis_within_column_limit()
	{
		$this->db->expects($this->once())
			->method('sql_build_array')
			->with('UPDATE', $this->callback(function($sql_ary) {
				// 40 emojis encoded as &#127881; (9 chars each = 360) must be trimmed to <= 255 without broken entities
				return utf8_strlen($sql_ary['item_name']) <= 255
					&& preg_match('/^(?:&#\d+;)+$/', $sql_ary['item_name']) === 1;
			}))
			->willReturn("item_name = 'test'");

		$this->db->expects($this->once())
			->method('sql_query');

		$data = [
			'parent_id'    => 0,
			'item_name'    => str_repeat('🎉', 40),
			'item_url'     => 'index.php',
			'item_icon'    => '',
			'item_target'  => '_self',
			'item_enabled' => 1,
			'item_desc'    => '',
		];

		$result = $this->operator->save_item($data, 1);
		$this->assertEquals(1, $result);
	}

	public function test_update_hierarchy_rejects_self_parenting_and_cycles()
	{
		$existing = [
			['item_id' => 1, 'parent_id' => 0, 'item_order' => 1],
			['item_id' => 2, 'parent_id' => 0, 'item_order' => 2],
		];

		// Only the initial SELECT in get_items_by_id_map() should run; no UPDATE should be executed
		$this->db->expects($this->exactly(2))
			->method('sql_query')
			->with($this->stringContains('SELECT * FROM'))
			->willReturn('result_handle');

		$this->db->expects($this->any())
			->method('sql_fetchrow')
			->willReturnOnConsecutiveCalls(
				$existing[0], $existing[1], false,
				$existing[0], $existing[1], false
			);

		// Self-parenting: item 1 has parent_id = 1
		$this->assertFalse($this->operator->update_hierarchy([
			['id' => 1, 'parent_id' => 1, 'order' => 1],
		]));

		// Cycle: 1 -> 2 and 2 -> 1
		$this->assertFalse($this->operator->update_hierarchy([
			['id' => 1, 'parent_id' => 2, 'order' => 1],
			['id' => 2, 'parent_id' => 1, 'order' => 1],
		]));
	}

	public function test_update_hierarchy_batches_updates_in_single_query()
	{
		$existing = [
			['item_id' => 1, 'parent_id' => 0, 'item_order' => 1],
			['item_id' => 2, 'parent_id' => 0, 'item_order' => 2],
		];

		$queries = [];
		$this->db->expects($this->exactly(2))
			->method('sql_query')
			->willReturnCallback(function($sql) use (&$queries) {
				$queries[] = $sql;
				return 'result_handle';
			});

		$this->db->expects($this->any())
			->method('sql_fetchrow')
			->willReturnOnConsecutiveCalls($existing[0], $existing[1], false);

		$this->db->expects($this->once())
			->method('sql_in_set')
			->with('item_id', [1, 2])
			->willReturn('item_id IN (1, 2)');

		$result = $this->operator->update_hierarchy([
			['id' => 1, 'parent_id' => 0, 'order' => 2],
			['id' => 2, 'parent_id' => 1, 'order' => 1],
		]);

		$this->assertTrue($result);
		$this->assertCount(2, $queries);
		$this->assertStringContainsString('CASE item_id', $queries[1]);
	}
}


