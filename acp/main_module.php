<?php
/**
*
* Header Menu extension for the phpBB Forum Software package.
*
* @copyright (c) 2026 Vinny
* @license GNU General Public License, version 2 (GPL-2.0)
*
*/

namespace vinny\menu\acp;

/**
 * ACP Module Class for Header Menu
 */
class main_module
{
	public $u_action;
	public $tpl_name;
	public $page_title;

	/**
	 * Main execution logic for ACP module.
	 *
	 * @param int    $id
	 * @param string $mode
	 */
	public function main($id, $mode)
	{
		global $phpbb_container;

		/** @var \phpbb\language\language $language */
		$language = $phpbb_container->get('language');

		/** @var \phpbb\template\template $template */
		$template = $phpbb_container->get('template');

		/** @var \phpbb\request\request_interface $request */
		$request = $phpbb_container->get('request');

		/** @var \phpbb\config\config $config */
		$config = $phpbb_container->get('config');

		$language->add_lang(['info_acp_menu', 'common'], 'vinny/menu');

		/** @var \vinny\menu\service\menu_operator $menu_operator */
		$menu_operator = $phpbb_container->get('vinny.menu.operator');

		$this->tpl_name = 'acp_menu_body';
		$this->page_title = $language->lang('ACP_HEADER_MENU_TITLE');

		$action = $request->variable('action', '');
		$item_id = $request->variable('item_id', 0);

		add_form_key('vinny_menu_manage');

		// Handle form submissions
		if ($request->is_set_post('submit_settings'))
		{
			if (!check_form_key('vinny_menu_manage'))
			{
				trigger_error($language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
			}

			$config->set('vinny_menu_enable', $request->variable('vinny_menu_enable', 1));
			$config->set('vinny_menu_search', $request->variable('vinny_menu_search', 0));
			$config->set('vinny_menu_bg_colour', $request->variable('vinny_menu_bg_colour', ''));
			$config->set('vinny_menu_bg_hover_colour', $request->variable('vinny_menu_bg_hover_colour', ''));
			$config->set('vinny_menu_text_colour', $request->variable('vinny_menu_text_colour', ''));
			$config->set('vinny_menu_text_hover_colour', $request->variable('vinny_menu_text_hover_colour', ''));
			$config->set('vinny_menu_sub_bg_colour', $request->variable('vinny_menu_sub_bg_colour', ''));
			$config->set('vinny_menu_sub_text_colour', $request->variable('vinny_menu_sub_text_colour', ''));
			$config->set('vinny_menu_sub_bg_hover', $request->variable('vinny_menu_sub_bg_hover', ''));
			$config->set('vinny_menu_sub_text_hover', $request->variable('vinny_menu_sub_text_hover', ''));
			$config->set('vinny_menu_sub_desc_colour', $request->variable('vinny_menu_sub_desc_colour', ''));

			trigger_error($language->lang('MENU_SETTINGS_SAVED') . adm_back_link($this->u_action));
		}

		if ($request->is_set_post('submit'))
		{
			if (!check_form_key('vinny_menu_manage'))
			{
				trigger_error($language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
			}

			$item_data = [
				'parent_id'		=> $request->variable('parent_id', 0),
				'item_name'		=> $request->variable('item_name', '', true),
				'item_desc'		=> $request->variable('item_desc', '', true),
				'item_url'		=> $request->variable('item_url', '', true),
				'item_icon'		=> $request->variable('item_icon', ''),
				'item_target'	=> $request->variable('item_target', '_self'),
				'item_enabled'	=> $request->variable('item_enabled', 1),
				'item_hide_groups' => $request->variable('item_hide_groups', [0]),
			];

			if (empty($item_data['item_name']))
			{
				trigger_error($language->lang('MENU_ITEM_NAME_REQUIRED') . adm_back_link($this->u_action), E_USER_WARNING);
			}

			$saved_id = $menu_operator->save_item($item_data, $item_id);
			if ($saved_id === false)
			{
				trigger_error($language->lang('MENU_MAX_DEPTH_REACHED') . adm_back_link($this->u_action), E_USER_WARNING);
			}

			$msg = ($item_id > 0) ? $language->lang('MENU_ITEM_UPDATED') : $language->lang('MENU_ITEM_ADDED');
			trigger_error($msg . adm_back_link($this->u_action));
		}

		// Handle GET actions
		switch ($action)
		{
			case 'delete':
				if (confirm_box(true))
				{
					$menu_operator->delete_item($item_id);

					trigger_error($language->lang('MENU_ITEM_DELETED') . adm_back_link($this->u_action));
				}
				else
				{
					$confirm_key = $menu_operator->has_children($item_id) ? 'CONFIRM_DELETE_MENU_ITEM_WITH_CHILDREN' : 'CONFIRM_DELETE_MENU_ITEM';
					confirm_box(false, $language->lang($confirm_key), build_hidden_fields([
						'i'			=> $id,
						'mode'		=> $mode,
						'action'	=> 'delete',
						'item_id'	=> $item_id,
					]));
				}
				break;

			case 'toggle':
				if (!check_link_hash($request->variable('hash', ''), 'toggle_enabled'))
				{
					if ($request->is_ajax())
					{
						$json_response = new \phpbb\json_response();
						$json_response->send(['success' => false, 'error' => $language->lang('FORM_INVALID')]);
					}
					trigger_error($language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
				}

				$new_status = $menu_operator->toggle_enabled($item_id);

				if ($request->is_ajax())
				{
					$icon_class	= ($new_status) ? 'fa-check-circle' : 'fa-times-circle';
					$icon_color	= ($new_status) ? '#228822' : '#bcbcbc';
					$title		= ($new_status) ? $language->lang('DISABLE') : $language->lang('ENABLE');

					$json_response = new \phpbb\json_response();
					$json_response->send(['success' => true, 'icon_class' => $icon_class, 'icon_color' => $icon_color, 'title' => $title]);
				}

				meta_refresh(0, $this->u_action);
				break;
		}

		// Prepare Edit mode data if editing
		$edit_item = [];
		if ($action === 'edit' && $item_id > 0)
		{
			$edit_item = $menu_operator->get_item($item_id);
		}

		// Fetch nested tree items for display
		$tree = $menu_operator->get_tree();
		$parents = $menu_operator->get_parent_options($item_id);

		$toggle_hash = generate_link_hash('toggle_enabled');

		foreach ($tree as $item)
		{
			$template->assign_block_vars('items', [
				'ID'			=> $item['item_id'],
				'NAME'			=> $item['item_name'],
				'URL'			=> $menu_operator->get_display_url($item['item_url']),
				'ICON'			=> $item['item_icon'],
				'TARGET'		=> $item['item_target'],
				'IS_ENABLED'	=> (bool) $item['item_enabled'],
				'U_EDIT'		=> $this->u_action . '&amp;action=edit&amp;item_id=' . $item['item_id'],
				'U_DELETE'		=> $this->u_action . '&amp;action=delete&amp;item_id=' . $item['item_id'],
				'U_TOGGLE'		=> $this->u_action . '&amp;action=toggle&amp;item_id=' . $item['item_id'] . '&amp;hash=' . $toggle_hash,
			]);

			if (!empty($item['children']))
			{
				foreach ($item['children'] as $child)
				{
					$template->assign_block_vars('items.children', [
						'ID'			=> $child['item_id'],
						'NAME'			=> $child['item_name'],
						'URL'			=> $menu_operator->get_display_url($child['item_url']),
						'ICON'			=> $child['item_icon'],
						'TARGET'		=> $child['item_target'],
						'IS_ENABLED'	=> (bool) $child['item_enabled'],
						'U_EDIT'		=> $this->u_action . '&amp;action=edit&amp;item_id=' . $child['item_id'],
						'U_DELETE'		=> $this->u_action . '&amp;action=delete&amp;item_id=' . $child['item_id'],
						'U_TOGGLE'		=> $this->u_action . '&amp;action=toggle&amp;item_id=' . $child['item_id'] . '&amp;hash=' . $toggle_hash,
					]);

					if (!empty($child['children']))
					{
						foreach ($child['children'] as $subchild)
						{
							$template->assign_block_vars('items.children.subchildren', [
								'ID'			=> $subchild['item_id'],
								'NAME'			=> $subchild['item_name'],
								'URL'			=> $menu_operator->get_display_url($subchild['item_url']),
								'ICON'			=> $subchild['item_icon'],
								'TARGET'		=> $subchild['item_target'],
								'IS_ENABLED'	=> (bool) $subchild['item_enabled'],
								'U_EDIT'		=> $this->u_action . '&amp;action=edit&amp;item_id=' . $subchild['item_id'],
								'U_DELETE'		=> $this->u_action . '&amp;action=delete&amp;item_id=' . $subchild['item_id'],
								'U_TOGGLE'		=> $this->u_action . '&amp;action=toggle&amp;item_id=' . $subchild['item_id'] . '&amp;hash=' . $toggle_hash,
							]);
						}
					}
				}
			}
		}

		// Populate parent dropdown options for form
		foreach ($parents as $p_id => $p_data)
		{
			$p_name = is_array($p_data) ? $p_data['name'] : $p_data;
			$p_level = is_array($p_data) ? $p_data['level'] : 1;
			$template->assign_block_vars('parent_options', [
				'ID'		=> $p_id,
				'NAME'		=> $p_name,
				'LEVEL'		=> $p_level,
				'SELECTED'	=> (!empty($edit_item) && $edit_item['parent_id'] == $p_id),
			]);
		}

		// Populate groups checkboxes for form
		$selected_groups = !empty($edit_item) ? ($edit_item['item_hide_groups'] ?? '') : '';
		$all_groups = $menu_operator->get_all_groups($selected_groups);
		foreach ($all_groups as $group)
		{
			$template->assign_block_vars('groups', [
				'ID'			=> $group['group_id'],
				'NAME'			=> $group['group_name'],
				'S_SELECTED'	=> $group['selected'],
			]);
		}

		// AJAX Reorder URL
		/** @var \phpbb\controller\helper $controller_helper */
		$controller_helper = $phpbb_container->get('controller.helper');
		$u_reorder_ajax = $controller_helper->route('vinny_menu_reorder', [
			'hash' => generate_link_hash('vinny_menu_reorder'),
		]);

		$template->assign_vars([
			'U_ACTION'				=> $this->u_action,
			'U_REORDER_AJAX'		=> $u_reorder_ajax,
			'S_MENU_ENABLE'			=> (bool) ($config['vinny_menu_enable'] ?? 1),
			'S_MENU_SEARCH'			=> (bool) ($config['vinny_menu_search'] ?? 0),
			'MENU_BG_COLOUR'		=> $config['vinny_menu_bg_colour'],
			'MENU_BG_HOVER_COLOUR'	=> $config['vinny_menu_bg_hover_colour'],
			'MENU_TEXT_COLOUR'		=> $config['vinny_menu_text_colour'],
			'MENU_TEXT_HOVER_COLOUR' => $config['vinny_menu_text_hover_colour'],
			'MENU_SUB_BG_COLOUR'	=> $config['vinny_menu_sub_bg_colour'],
			'MENU_SUB_TEXT_COLOUR'	=> $config['vinny_menu_sub_text_colour'],
			'MENU_SUB_BG_HOVER'		=> $config['vinny_menu_sub_bg_hover'],
			'MENU_SUB_TEXT_HOVER'	=> $config['vinny_menu_sub_text_hover'],
			'MENU_SUB_DESC_COLOUR'	=> $config['vinny_menu_sub_desc_colour'],
			'S_EDIT'				=> !empty($edit_item),
			'ITEM_ID'				=> !empty($edit_item) ? $edit_item['item_id'] : 0,
			'ITEM_NAME'				=> !empty($edit_item) ? $edit_item['item_name'] : '',
			'ITEM_DESC'				=> !empty($edit_item) ? $edit_item['item_desc'] : '',
			'ITEM_URL'				=> !empty($edit_item) ? $edit_item['item_url'] : '',
			'ITEM_ICON'				=> !empty($edit_item) ? $edit_item['item_icon'] : '',
			'ITEM_TARGET'			=> !empty($edit_item) ? $edit_item['item_target'] : '_self',
			'ITEM_ENABLED'			=> !empty($edit_item) ? $edit_item['item_enabled'] : 1,
			'PARENT_ID'				=> !empty($edit_item) ? $edit_item['parent_id'] : 0,
		]);
	}
}
