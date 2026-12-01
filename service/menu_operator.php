<?php
/**
*
* Header Menu extension for the phpBB Forum Software package.
*
* @copyright (c) 2026 Vinny
* @license GNU General Public License, version 2 (GPL-2.0)
*
*/

namespace vinny\menu\service;

/**
 * Menu Operator Service for Header Menu
 */
class menu_operator
{
	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	/** @var string */
	protected $table_name;

	/** @var \phpbb\user */
	protected $user;

	/** @var string */
	protected $phpbb_root_path;

	/** @var \phpbb\cache\driver\driver_interface|null */
	protected $cache;

	/** @var \phpbb\group\helper|null */
	protected $group_helper;

	/**
	 * Constructor
	 *
	 * @param \phpbb\db\driver\driver_interface         $db
	 * @param string                                    $table_name
	 * @param \phpbb\user                               $user
	 * @param string                                    $phpbb_root_path
	 * @param \phpbb\cache\driver\driver_interface|null $cache
	 * @param \phpbb\group\helper|null                  $group_helper
	 */
	public function __construct(
		\phpbb\db\driver\driver_interface $db,
		$table_name,
		\phpbb\user $user,
		$phpbb_root_path,
		\phpbb\cache\driver\driver_interface $cache = null,
		\phpbb\group\helper $group_helper = null
	)
	{
		$this->db = $db;
		$this->table_name = $table_name;
		$this->user = $user;
		$this->phpbb_root_path = $phpbb_root_path;
		$this->cache = $cache;
		$this->group_helper = $group_helper;
	}

	/**
	 * Get a single menu item by ID.
	 *
	 * @param int $item_id
	 * @return array|bool
	 */
	public function get_item($item_id)
	{
		$sql = 'SELECT * FROM ' . $this->table_name . '
			WHERE item_id = ' . (int) $item_id;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return $row;
	}

	/**
	 * Fetch all menu items ordered by item_order and item_id.
	 *
	 * @return array
	 */
	public function get_all_items()
	{
		$sql = 'SELECT * FROM ' . $this->table_name . '
			ORDER BY item_order ASC, item_id ASC';
		$result = $this->db->sql_query($sql);
		$items = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$items[] = $row;
		}
		$this->db->sql_freeresult($result);

		return $items;
	}

	/**
	 * Fetch all items as a 3-level tree structure (for ACP or frontend).
	 *
	 * @return array
	 */
	public function get_tree()
	{
		$all_items = [];
		$sql = 'SELECT * FROM ' . $this->table_name . '
			ORDER BY item_order ASC, item_id ASC';
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$row['formatted_url'] = $this->format_url($row['item_url']);
			$all_items[$row['item_id']] = $row;
			$all_items[$row['item_id']]['children'] = [];
		}
		$this->db->sql_freeresult($result);

		$tree = [];
		foreach ($all_items as $id => $item)
		{
			if ($item['parent_id'] > 0 && isset($all_items[$item['parent_id']]))
			{
				$all_items[$item['parent_id']]['children'][] = &$all_items[$id];
			}
			else if ($item['parent_id'] == 0)
			{
				$tree[] = &$all_items[$id];
			}
		}

		return $tree;
	}

	/**
	 * Get potential parent items with hierarchical formatting.
	 *
	 * @param int $exclude_id Item ID to exclude (e.g. current item when editing)
	 * @return array Map of item_id => formatted_name
	 */
	public function get_parent_options($exclude_id = 0)
	{
		$exclude_id = (int) $exclude_id;
		$sql = 'SELECT item_id, parent_id, item_name FROM ' . $this->table_name . '
			ORDER BY item_order ASC, item_name ASC';
		$result = $this->db->sql_query($sql);
		$all = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$all[] = $row;
		}
		$this->db->sql_freeresult($result);

		$excluded_ids = [];
		if ($exclude_id > 0)
		{
			$excluded_list = [$exclude_id];
			$this->collect_descendant_ids($all, $exclude_id, $excluded_list);
			$excluded_ids = array_flip($excluded_list);
		}

		$all_map = [];
		foreach ($all as $item)
		{
			$all_map[(int) $item['item_id']] = $item;
		}

		$subtree_height = ($exclude_id > 0) ? $this->get_subtree_height($exclude_id, $all_map) : 0;

		$parents = [];
		$this->build_parent_tree($all, 0, 0, $parents, $excluded_ids, $subtree_height, $all_map);

		return $parents;
	}

	/**
	 * Fetch all items mapped by item_id.
	 *
	 * @return array
	 */
	public function get_items_by_id_map()
	{
		$items = $this->get_all_items();
		$map = [];
		foreach ($items as $item)
		{
			$map[(int) $item['item_id']] = $item;
		}
		return $map;
	}

	/**
	 * Get 1-based hierarchy level of an item (1 = Root, 2 = Submenu, 3 = Sub-submenu).
	 *
	 * @param int   $item_id
	 * @param array $all_items
	 * @return int
	 */
	public function get_item_level($item_id, array $all_items = [])
	{
		$item_id = (int) $item_id;
		if ($item_id <= 0)
		{
			return 0;
		}

		if (empty($all_items))
		{
			$all_items = $this->get_items_by_id_map();
		}

		$level = 1;
		$current_id = $item_id;
		$visited = [];

		while (isset($all_items[$current_id]) && (int) $all_items[$current_id]['parent_id'] > 0)
		{
			if (isset($visited[$current_id]))
			{
				break;
			}
			$visited[$current_id] = true;
			$current_id = (int) $all_items[$current_id]['parent_id'];
			$level++;
		}

		return $level;
	}

	/**
	 * Get maximum height of descendants under item_id (0 = leaf, 1 = children, 2 = subchildren).
	 *
	 * @param int   $item_id
	 * @param array $all_items
	 * @return int
	 */
	public function get_subtree_height($item_id, array $all_items = [])
	{
		$item_id = (int) $item_id;
		if ($item_id <= 0)
		{
			return 0;
		}

		if (empty($all_items))
		{
			$all_items = $this->get_items_by_id_map();
		}

		$max_height = 0;
		foreach ($all_items as $item)
		{
			if ((int) $item['parent_id'] === $item_id)
			{
				$child_height = 1 + $this->get_subtree_height((int) $item['item_id'], $all_items);
				if ($child_height > $max_height)
				{
					$max_height = $child_height;
				}
			}
		}

		return $max_height;
	}

	/**
	 * Recursive helper to build parent dropdown options with indentation.
	 *
	 * @param array $items
	 * @param int   $parent_id
	 * @param int   $depth
	 * @param array &$result
	 * @param array $excluded_ids Map of excluded item IDs
	 * @param int   $subtree_height
	 * @param array $all_map
	 */
	protected function build_parent_tree($items, $parent_id, $depth, &$result, array $excluded_ids = [], $subtree_height = 0, array $all_map = [])
	{
		foreach ($items as $item)
		{
			$id = (int) $item['item_id'];
			if (isset($excluded_ids[$id]))
			{
				continue;
			}

			if ((int) $item['parent_id'] === (int) $parent_id)
			{
				$candidate_level = $depth + 1;
				if (($candidate_level + 1 + $subtree_height) <= 3)
				{
					$prefix = str_repeat('   ', $depth) . ($depth > 0 ? '└-- ' : '');
					$result[$id] = [
						'name'  => $prefix . $item['item_name'],
						'level' => $candidate_level,
					];

					if ($depth < 1)
					{
						$this->build_parent_tree($items, $id, $depth + 1, $result, $excluded_ids, $subtree_height, $all_map);
					}
				}
			}
		}
	}

	/**
	 * Save (insert or update) a menu item.
	 *
	 * @param array $data Item field values
	 * @param int   $item_id 0 to insert, >0 to update
	 * @return int|bool Saved item_id or false if max depth exceeded
	 */
	public function save_item(array $data, $item_id = 0)
	{
		$item_id = (int) $item_id;
		$parent_id = (int) ($data['parent_id'] ?? 0);

		// Prevent self-parenting
		if ($item_id > 0 && $parent_id === $item_id)
		{
			$parent_id = 0;
		}

		// Depth restriction: max depth = 3 levels
		if ($parent_id > 0)
		{
			$parent_level = $this->get_item_level($parent_id);

			$subtree_height = 0;
			if ($item_id > 0)
			{
				$all_map = $this->get_items_by_id_map();
				$subtree_height = $this->get_subtree_height($item_id, $all_map);
			}

			if (($parent_level + 1 + $subtree_height) > 3)
			{
				return false;
			}
		}
		else
		{
			$parent_level = 0;
		}

		$hide_groups = $data['item_hide_groups'] ?? '';
		if (is_array($hide_groups))
		{
			$hide_groups = implode(',', array_filter(array_map('intval', $hide_groups)));
		}
		else
		{
			$hide_groups = (string) $hide_groups;
		}

		// Only Level 2 and Level 3 items (children of Level 1 or Level 2 parent) can have item_desc (max 60 chars)
		$item_desc = ($parent_level === 1 || $parent_level === 2) ? $this->prepare_text_field($data['item_desc'] ?? '', 60, 255) : '';
		$item_name = $this->prepare_text_field($data['item_name'] ?? '', 255, 255);

		$item_url = truncate_string((string) ($data['item_url'] ?? ''), 255, 255);
		$item_icon = truncate_string((string) ($data['item_icon'] ?? ''), 100, 100);
		$item_target = (string) ($data['item_target'] ?? '_self');
		if (!in_array($item_target, ['_self', '_blank'], true))
		{
			$item_target = '_self';
		}

		$sql_ary = [
			'parent_id'			=> $parent_id,
			'item_name'			=> $item_name,
			'item_url'			=> $item_url,
			'item_icon'			=> $item_icon,
			'item_target'		=> $item_target,
			'item_enabled'		=> (int) ($data['item_enabled'] ?? 1),
			'item_hide_groups'	=> $hide_groups,
			'item_desc'			=> $item_desc,
		];

		if ($item_id > 0)
		{
			$sql = 'UPDATE ' . $this->table_name . '
				SET ' . $this->db->sql_build_array('UPDATE', $sql_ary) . '
				WHERE item_id = ' . (int) $item_id;
			$this->db->sql_query($sql);

			$this->purge_cache();

			return $item_id;
		}
		else
		{
			// Get highest order
			$sql = 'SELECT MAX(item_order) as max_order FROM ' . $this->table_name;
			$result = $this->db->sql_query($sql);
			$max_order = (int) $this->db->sql_fetchfield('max_order');
			$this->db->sql_freeresult($result);

			$sql_ary['item_order'] = $max_order + 1;

			$sql = 'INSERT INTO ' . $this->table_name . ' ' . $this->db->sql_build_array('INSERT', $sql_ary);
			$this->db->sql_query($sql);

			$new_id = (int) $this->db->sql_nextid();

			$this->purge_cache();

			return $new_id;
		}
	}

	/**
	 * Truncate a text field without splitting HTML entities and encode 4-byte UTF-8 characters
	 * while ensuring the encoded result fits within the database column limit.
	 *
	 * @param string $text
	 * @param int    $max_chars        Maximum visual characters
	 * @param int    $max_store_length Maximum storage length in the database column
	 * @return string
	 */
	protected function prepare_text_field($text, $max_chars, $max_store_length = 255)
	{
		$text = (string) $text;
		if ($text === '')
		{
			return '';
		}

		$text = truncate_string($text, $max_chars, $max_store_length);
		$encoded = utf8_encode_ucr($text);

		if (utf8_strlen($encoded) > $max_store_length)
		{
			$chars = utf8_str_split(html_entity_decode($text, ENT_COMPAT, 'UTF-8'));
			$chars = array_map(function($char) {
				return utf8_encode_ucr(utf8_htmlspecialchars($char));
			}, $chars);

			while (!empty($chars) && utf8_strlen(implode('', $chars)) > $max_store_length)
			{
				array_pop($chars);
			}
			$encoded = implode('', $chars);
		}

		return $encoded;
	}

	/**
	 * Bulk update item hierarchy (parent_id and item_order) from nested SortableJS output.
	 * Validates the complete proposed hierarchy before writing (existing IDs, no self-parenting,
	 * no cycles, max depth 3) and applies changed rows in a single batched UPDATE query.
	 *
	 * @param array $items List of array('id' => int, 'parent_id' => int, 'order' => int)
	 * @return bool True if the hierarchy is valid (and updated if changed), false if rejected
	 */
	public function update_hierarchy(array $items)
	{
		if (empty($items))
		{
			return false;
		}

		$all_map = $this->get_items_by_id_map();
		if (empty($all_map))
		{
			return false;
		}

		// Build complete proposed parent map starting from current DB state
		$proposed_parents = [];
		foreach ($all_map as $existing_id => $row)
		{
			$proposed_parents[(int) $existing_id] = (int) $row['parent_id'];
		}

		$proposed_orders = [];
		foreach ($items as $item)
		{
			$id = (int) ($item['id'] ?? 0);
			$parent_id = (int) ($item['parent_id'] ?? 0);
			$order = (int) ($item['order'] ?? 0);

			// Require existing item ID
			if ($id <= 0 || !isset($all_map[$id]))
			{
				return false;
			}

			// Reject self-parenting or non-existent parent ID
			if ($parent_id < 0 || $parent_id === $id || ($parent_id > 0 && !isset($all_map[$parent_id])))
			{
				return false;
			}

			$proposed_parents[$id] = $parent_id;
			$proposed_orders[$id] = $order;
		}

		if (empty($proposed_orders))
		{
			return false;
		}

		// Validate the complete proposed tree for cycles and max depth (3 levels)
		foreach ($proposed_parents as $id => $parent_id)
		{
			$visited = [$id => true];
			$depth = 1;
			$curr_parent = $parent_id;

			while ($curr_parent > 0)
			{
				if (!isset($proposed_parents[$curr_parent]) || isset($visited[$curr_parent]))
				{
					return false;
				}

				$visited[$curr_parent] = true;
				$depth++;

				if ($depth > 3)
				{
					return false;
				}

				$curr_parent = $proposed_parents[$curr_parent];
			}
		}

		// Collect only items that actually changed
		$changed_ids = [];
		$parent_cases = [];
		$order_cases = [];

		foreach ($proposed_orders as $id => $order)
		{
			$new_parent = $proposed_parents[$id];
			if ($new_parent !== (int) $all_map[$id]['parent_id'] || $order !== (int) $all_map[$id]['item_order'])
			{
				$changed_ids[] = $id;
				$parent_cases[] = 'WHEN ' . $id . ' THEN ' . $new_parent;
				$order_cases[] = 'WHEN ' . $id . ' THEN ' . $order;
			}
		}

		if (!empty($changed_ids))
		{
			$sql = 'UPDATE ' . $this->table_name . '
				SET parent_id = CASE item_id ' . implode(' ', $parent_cases) . ' ELSE parent_id END,
					item_order = CASE item_id ' . implode(' ', $order_cases) . ' ELSE item_order END
				WHERE ' . $this->db->sql_in_set('item_id', $changed_ids);
			$this->db->sql_query($sql);
			$this->purge_cache();
		}

		return true;
	}

	/**
	 * Check if item has any child items.
	 *
	 * @param int $item_id
	 * @return bool
	 */
	public function has_children($item_id)
	{
		$sql = 'SELECT item_id FROM ' . $this->table_name . '
			WHERE parent_id = ' . (int) $item_id;
		$result = $this->db->sql_query_limit($sql, 1);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return (bool) $row;
	}

	/**
	 * Delete a menu item and all of its sub-items recursively.
	 *
	 * @param int $item_id
	 */
	public function delete_item($item_id)
	{
		$item_id = (int) $item_id;
		if ($item_id <= 0)
		{
			return;
		}

		$all_items = $this->get_all_items();
		$ids_to_delete = [$item_id];
		$this->collect_descendant_ids($all_items, $item_id, $ids_to_delete);

		$sql = 'DELETE FROM ' . $this->table_name . '
			WHERE ' . $this->db->sql_in_set('item_id', $ids_to_delete);
		$this->db->sql_query($sql);

		$this->purge_cache();
	}

	/**
	 * In-memory recursive helper to collect child item IDs from cached array.
	 *
	 * @param array $all_items
	 * @param int   $parent_id
	 * @param array &$collected
	 */
	protected function collect_descendant_ids($all_items, $parent_id, &$collected)
	{
		foreach ($all_items as $item)
		{
			if ((int) $item['parent_id'] === (int) $parent_id)
			{
				$child_id = (int) $item['item_id'];
				$collected[] = $child_id;
				$this->collect_descendant_ids($all_items, $child_id, $collected);
			}
		}
	}

	/**
	 * Toggle item enabled state.
	 *
	 * @param int $item_id
	 * @return int New state (1 or 0)
	 */
	public function toggle_enabled($item_id)
	{
		$item = $this->get_item($item_id);
		if ($item)
		{
			$new_state = $item['item_enabled'] ? 0 : 1;
			$sql = 'UPDATE ' . $this->table_name . '
				SET item_enabled = ' . $new_state . '
				WHERE item_id = ' . (int) $item_id;
			$this->db->sql_query($sql);

			$this->purge_cache();

			return $new_state;
		}
		return 0;
	}

	/**
	 * Check if an item should be hidden for given user groups and primary group.
	 *
	 * Note on intentional group evaluation behavior:
	 * Group visibility follows an additive privilege model. If an item is hidden from
	 * a base group (e.g. Registered Users), a user who also belongs to an unhidden
	 * non-base secondary group (such as a custom group, or Newly Registered Users) will
	 * retain visibility of the item. To hide an item from both Registered and Newly Registered
	 * users, administrators can select both group checkboxes independently in the ACP.
	 *
	 * @param array $user_groups All group IDs user belongs to
	 * @param int   $primary_group User's default/primary group ID
	 * @param array $hidden_groups Hidden group IDs from item configuration
	 * @param array $base_groups Base group IDs (REGISTERED, REGISTERED_COPPA)
	 * @return bool True if item should be hidden, false if visible
	 */
	public function is_item_hidden(array $user_groups, $primary_group, array $hidden_groups, array $base_groups = [2, 3])
	{
		if (empty($hidden_groups) || empty($user_groups))
		{
			return false;
		}

		$primary_group = (int) $primary_group;

		// User's primary group is in hidden_groups
		if ($primary_group > 0 && in_array($primary_group, $hidden_groups, true))
		{
			// If primary group is a base group (e.g. REGISTERED), check if user has an unhidden secondary group
			if (in_array($primary_group, $base_groups, true))
			{
				$secondary_groups = array_diff($user_groups, $base_groups);
				$unhidden_secondary = array_diff($secondary_groups, $hidden_groups);

				if (empty($unhidden_secondary))
				{
					return true;
				}

				return false;
			}

			// Primary group is a specific group (e.g. Administrators or Global Mods) and is marked hidden -> HIDE!
			return true;
		}

		// User's primary group is a non-base specific group and is NOT in hidden_groups (e.g. Primary = Administrators) -> VISIBLE!
		if ($primary_group > 0 && !in_array($primary_group, $base_groups, true))
		{
			return false;
		}

		// Fallback for primary group = base group or 0: check if all non-base user groups are hidden
		$non_base_user_groups = array_diff($user_groups, $base_groups);
		if (!empty($non_base_user_groups))
		{
			$unhidden_groups = array_diff($non_base_user_groups, $hidden_groups);
			if (empty($unhidden_groups))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Purge menu cached data.
	 *
	 * @return void
	 */
	public function purge_cache()
	{
		if ($this->cache !== null)
		{
			$this->cache->destroy('_vinny_menu_items');
			$this->cache->destroy('_vinny_menu_reg_groups');
		}
	}

	/**
	 * Get base registered group IDs (e.g. REGISTERED and REGISTERED_COPPA).
	 *
	 * @return array
	 */
	public function get_registered_group_ids()
	{
		$ids = ($this->cache !== null) ? $this->cache->get('_vinny_menu_reg_groups') : false;

		if (is_array($ids))
		{
			return $ids;
		}

		$sql = 'SELECT group_id FROM ' . GROUPS_TABLE . "
			WHERE group_name IN ('REGISTERED', 'REGISTERED_COPPA')";
		$result = $this->db->sql_query($sql);
		$ids = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$ids[] = (int) $row['group_id'];
		}
		$this->db->sql_freeresult($result);

		$ids = !empty($ids) ? $ids : [2, 3];

		if ($this->cache !== null)
		{
			$this->cache->put('_vinny_menu_reg_groups', $ids, 86400);
		}

		return $ids;
	}

	/**
	 * Get structured menu tree for frontend output.
	 *
	 * @return array
	 */
	public function get_visible_menu_tree()
	{
		$items = ($this->cache !== null) ? $this->cache->get('_vinny_menu_items') : false;

		if (!is_array($items))
		{
			$sql = 'SELECT * FROM ' . $this->table_name . '
				WHERE item_enabled = 1
				ORDER BY item_order ASC, item_id ASC';
			$result = $this->db->sql_query($sql);

			$items = [];
			while ($row = $this->db->sql_fetchrow($result))
			{
				$items[] = $row;
			}
			$this->db->sql_freeresult($result);

			if ($this->cache !== null)
			{
				$this->cache->put('_vinny_menu_items', $items);
			}
		}

		if (empty($items))
		{
			return [];
		}

		// Check if any enabled item has group restrictions configured
		$has_group_restrictions = false;
		foreach ($items as $item)
		{
			if (!empty($item['item_hide_groups']))
			{
				$has_group_restrictions = true;
				break;
			}
		}

		$user_id = isset($this->user->data['user_id']) ? (int) $this->user->data['user_id'] : 0;
		$primary_group = isset($this->user->data['group_id']) ? (int) $this->user->data['group_id'] : 0;
		$is_bot = !empty($this->user->data['is_bot']);
		$is_anonymous = ($user_id <= 0 || (defined('ANONYMOUS') && $user_id === (int) ANONYMOUS) || $user_id === 1);

		$user_groups = [];
		$base_groups = [2, 3];

		if ($has_group_restrictions)
		{
			$base_groups = $this->get_registered_group_ids();

			if ($is_anonymous || $is_bot)
			{
				$user_groups = ($primary_group > 0) ? [$primary_group] : [];
			}
			else
			{
				$user_groups = ($user_id > 0) ? $this->get_user_group_ids($user_id) : [];
				if (empty($user_groups) && $primary_group > 0)
				{
					$user_groups = [$primary_group];
				}
			}
		}

		$all_items = [];
		foreach ($items as $row)
		{
			if ($has_group_restrictions && !empty($row['item_hide_groups']))
			{
				$hidden_groups = array_map('intval', explode(',', $row['item_hide_groups']));
				if ($this->is_item_hidden($user_groups, $primary_group, $hidden_groups, $base_groups))
				{
					continue;
				}
			}

			$row['formatted_url'] = $this->format_url($row['item_url']);
			$all_items[$row['item_id']] = $row;
			$all_items[$row['item_id']]['children'] = [];
		}

		$tree = [];
		foreach ($all_items as $id => $item)
		{
			if ($item['parent_id'] > 0 && isset($all_items[$item['parent_id']]))
			{
				$all_items[$item['parent_id']]['children'][] = &$all_items[$id];
			}
			else if ($item['parent_id'] == 0)
			{
				$tree[] = &$all_items[$id];
			}
		}

		return $tree;
	}

	/**
	 * Get list of group IDs for a user.
	 *
	 * @param int $user_id
	 * @return array
	 */
	public function get_user_group_ids($user_id)
	{
		$user_id = (int) $user_id;
		if ($user_id <= 0)
		{
			return [];
		}

		// Guests / Anonymous users do not have secondary groups in USER_GROUP_TABLE
		if ((defined('ANONYMOUS') && $user_id === (int) ANONYMOUS) || $user_id === 1)
		{
			$primary = isset($this->user->data['group_id']) ? (int) $this->user->data['group_id'] : 1;
			return [$primary];
		}

		$groups = [];
		$sql = 'SELECT group_id FROM ' . USER_GROUP_TABLE . '
			WHERE user_id = ' . (int) $user_id . '
				AND user_pending = 0';
		$result = $this->db->sql_query($sql, 3600);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$groups[] = (int) $row['group_id'];
		}
		$this->db->sql_freeresult($result);

		return $groups;
	}

	/**
	 * Get list of all board groups formatted for ACP checkboxes.
	 *
	 * @param string|array $selected
	 * @return array List of group arrays with group_id, group_name, selected
	 */
	public function get_all_groups($selected = '')
	{
		if (is_string($selected))
		{
			$selected = !empty($selected) ? array_map('intval', explode(',', $selected)) : [];
		}
		else if (is_array($selected))
		{
			$selected = array_map('intval', $selected);
		}
		else
		{
			$selected = [];
		}

		$sql = 'SELECT group_id, group_name, group_type FROM ' . GROUPS_TABLE . "
			WHERE group_name <> 'BOTS'
			ORDER BY group_name ASC";
		$result = $this->db->sql_query($sql);
		$groups = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$g_id = (int) $row['group_id'];
			$g_name = ($this->group_helper !== null) ? $this->group_helper->get_name($row['group_name']) : ((defined('GROUP_SPECIAL') && (int) $row['group_type'] === GROUP_SPECIAL && isset($this->user->lang['G_' . $row['group_name']])) ? $this->user->lang['G_' . $row['group_name']] : $row['group_name']);
			$groups[] = [
				'group_id'   => $g_id,
				'group_name' => $g_name,
				'selected'   => in_array($g_id, $selected, true),
			];
		}
		$this->db->sql_freeresult($result);

		return $groups;
	}

	/**
	 * Format URL (append append_sid if relative forum URL).
	 *
	 * @param string $url
	 * @return string
	 */
	protected function format_url($url)
	{
		$url = trim($url);

		if ($url === '')
		{
			return '#';
		}

		// External link, anchor, mailto or void javascript
		if (preg_match('#^(https?://|//|\#|mailto:|javascript:)#i', $url))
		{
			return $url;
		}

		// Relative forum URL
		$clean_url = ltrim($url, '/');
		return append_sid($this->phpbb_root_path . $clean_url);
	}

	/**
	 * Format URL for display in ACP item list.
	 * Returns full board URL for relative internal links
	 *
	 * @param string $url
	 * @return string
	 */
	public function get_display_url($url)
	{
		$url = trim($url);

		if ($url === '' || $url === '#')
		{
			return $url;
		}

		// External link, anchor, mailto or void javascript
		if (preg_match('#^(https?://|//|\#|mailto:|javascript:)#i', $url))
		{
			return $url;
		}

		// Relative internal link: prefix with full board URL
		$clean_url = ltrim($url, '/');
		if (function_exists('generate_board_url'))
		{
			return generate_board_url() . '/' . $clean_url;
		}

		return $clean_url;
	}
}
