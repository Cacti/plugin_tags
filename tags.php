<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 |                                                                         |
 | This program is distributed in the hope that it will be useful,         |
 | but WITHOUT ANY WARRANTY; without even the implied warranty of          |
 | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the           |
 | GNU General Public License for more details.                            |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | This code is designed, written, and maintained by the Cacti Group. See  |
 | about.php and/or the AUTHORS file for specific developer information.   |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

chdir('../../');
require_once('./include/auth.php');

/** @var array<string,mixed> $config */
require_once($config['base_path'] . '/plugins/tags/include/functions.php');
require($config['base_path'] . '/plugins/tags/include/arrays.php');

$tags_actions_menu = [
	1 => __('Delete', 'tags'),
	2 => __('Disable', 'tags'),
	3 => __('Enable', 'tags'),
	4 => __('Archive', 'tags'),
];

set_default_action();

$tags_can_manage = api_plugin_user_realm_auth('tags_manage.php');

if (in_array(get_request_var('action'), ['ajax_graphs', 'ajax_sites', 'save', 'actions', 'edit'], true) && !$tags_can_manage) {
	if (str_starts_with(get_request_var('action'), 'ajax_')) {
		print json_encode([]);
		exit;
	}

	raise_message('tags_manage_denied', __('You are not permitted to manage tags.', 'tags'), MESSAGE_LEVEL_ERROR);
	header('Location: ' . htmlspecialchars(basename($_SERVER['PHP_SELF'])) . '?header=false');
	exit;
}

// Changes must come from a POST so Cacti's CSRF token check applies.
if (in_array(get_request_var('action'), ['save', 'actions'], true) && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	header('Location: ' . htmlspecialchars(basename($_SERVER['PHP_SELF'])) . '?header=false');
	exit;
}

// An existing tag may only be opened or saved by a user who may view what it is attached to.
if (in_array(get_request_var('action'), ['edit', 'save'], true) && (int) get_filter_request_var('id') > 0 &&
	cacti_sizeof(plugin_tags_hidden_ids('plugin_tags_event', [(int) get_filter_request_var('id')]))) {
	plugin_tags_raise_denied();
	header('Location: ' . htmlspecialchars(basename($_SERVER['PHP_SELF'])) . '?header=false');
	exit;
}

switch (get_request_var('action')) {
	case 'ajax_hosts':
		get_allowed_ajax_hosts(false, false);

		break;
	case 'ajax_graphs':
		if (!isempty_request_var('host_id')) {
			$sql_where = 'WHERE host_id = ' . get_filter_request_var('host_id');
		} else {
			$sql_where = '';
		}
		get_allowed_ajax_graphs($sql_where);

		break;
	case 'ajax_sites':
		tags_get_ajax_sites();

		break;
	case 'save':
		form_save();

		break;
	case 'actions':
		form_actions();

		break;
	case 'edit':
		top_header();
		tags_edit();
		bottom_footer();

		break;
	default:
		top_header();
		tags_list();
		bottom_footer();

		break;
}

/**
 * Handles the bulk-actions form for the Tags list (delete/disable/enable/
 * archive). On first display, renders the confirmation dialog listing the
 * selected tags; once confirmed, applies the chosen action to each
 * selected row in either the active or archive table. Invoked from this
 * file's dispatcher when the request's 'action' is 'actions'.
 *
 * @return void Either redirects back to this page after applying the
 *              action, or prints the confirmation dialog and returns
 *              nothing.
 *
 * @global array $tags_actions_menu Map of bulk-action ids to their display
 *                                  labels, used to populate the actions
 *                                  dropdown/confirmation title.
 */
function form_actions(): void {
	global $tags_actions_menu;

	if (!in_array(get_filter_request_var('drp_action'), [1, 2, 3, 4], true)) {
		header('Location: ' . htmlspecialchars(basename($_SERVER['PHP_SELF'])) . '?header=false');
		exit;
	}

	$sql_table = 'plugin_tags_event';

	// Archive moves active tags whichever list the request names, so the
	// permission check must read the table the action changes.
	if (get_filter_request_var('is_archive') && get_filter_request_var('drp_action') != 4) {
		$sql_table = 'plugin_tags_event_archive';
	}

	// if we are to save this form, instead of display it
	if (isset_request_var('selected_items')) {
		$selected_items = sanitize_unserialize_selected_items(get_nfilter_request_var('selected_items'));

		if ($selected_items != false) {
			// act only on tags the user may view
			$selected_items = array_values(array_diff(array_map(intval(...), $selected_items), plugin_tags_hidden_ids($sql_table, $selected_items)));

			if (get_filter_request_var('drp_action') == 1) {
				if (cacti_sizeof($selected_items)) {
					foreach ($selected_items as $item) {
						db_execute_prepared("DELETE FROM $sql_table WHERE id = ?", [$item]);
					}
				}
			} elseif (get_filter_request_var('drp_action') == 2) { // disable
				foreach ($selected_items as $item) {
					db_execute_prepared("UPDATE $sql_table SET enabled = '' WHERE id = ?", [$item]);
				}
			} elseif (get_filter_request_var('drp_action') == 3) { // enable
				foreach ($selected_items as $item) {
					db_execute_prepared("UPDATE $sql_table SET enabled = 'on' WHERE id = ?", [$item]);
				}
			} elseif (get_filter_request_var('drp_action') == 4) { // archive
				plugin_tags_move_old_events($selected_items);
			}
		}

		header('Location: ' . htmlspecialchars(basename($_SERVER['PHP_SELF'])) . '?header=false');
		exit;
	}

	// setup some variables
	$item_list   = '';
	$items_array = [];

	// loop through each of the graphs selected on the previous page and get more info about them
	foreach ($_POST as $var => $val) {
		if (preg_match('/^chk_([0-9]+)$/', $var, $matches)) {
			// ================= input validation =================
			input_validate_input_number($matches[1]);
			// ====================================================

			$items_array[] = $matches[1];
		}
	}

	// leave out tags the user may not view before their descriptions are shown
	$items_array = array_values(array_diff(array_map(intval(...), $items_array), plugin_tags_hidden_ids($sql_table, $items_array)));

	foreach ($items_array as $item) {
		$item_list .= '<li>' . html_escape(db_fetch_cell_prepared("SELECT description FROM $sql_table WHERE id = ?", [$item])) . '</li>';
	}

	top_header();

	form_start(htmlspecialchars(basename($_SERVER['PHP_SELF'])));

	html_start_box($tags_actions_menu[get_filter_request_var('drp_action')], '60%', false, 3, 'center', '');

	$save_html = '';

	if (cacti_sizeof($items_array) > 0) {
		if (get_filter_request_var('drp_action') == 1) {
			print "	<tr>
					<td class='topBoxAlt'>
						<p>" . __n('Click \'Continue\' to delete the following item.', 'Click \'Continue\' to delete following items.', cacti_sizeof($items_array), 'tags') . "</p>
						<div class='itemlist'><ul>$item_list</ul></div>
					</td>
				</tr>";

			$save_html = "<input class='cactiReturnTo' type='button' value='" . __esc('Cancel') . "'>&nbsp;<input type='submit' value='" . __esc('Continue') . "' title='" . __esc_n('Delete item', 'Delete items', cacti_sizeof($items_array)) . "'>";
		} elseif (get_filter_request_var('drp_action') == 2) { // disable
			print "<tr>
					<td class='topBoxAlt'>
						<p>" . __n('Click \'Continue\' to disable the following item.', 'Click \'Continue\' to disable following items.', cacti_sizeof($items_array), 'tags') . "</p>
						<div class='itemlist'><ul>$item_list</ul></div>
					</td>
				</tr>";

			$save_html = "<input class='cactiReturnTo' type='button' value='" . __esc('Cancel') . "'>&nbsp;<input type='submit' value='" . __esc('Continue') . "' title='" . __esc_n('Disable item', 'Disable items', cacti_sizeof($items_array)) . "'>";
		} elseif (get_filter_request_var('drp_action') == 3) { // enable
			print "<tr>
					<td class='topBoxAlt'>
						<p>" . __n('Click \'Continue\' to enable the following item.', 'Click \'Continue\' to enable following items.', cacti_sizeof($items_array), 'tags') . "</p>
						<div class='itemlist'><ul>$item_list</ul></div>
					</td>
				</tr>";

			$save_html = "<input class='cactiReturnTo' type='button' value='" . __esc('Cancel') . "'>&nbsp;<input type='submit' value='" . __esc('Continue') . "' title='" . __esc_n('Enable item', 'Enable items', cacti_sizeof($items_array)) . "'>";
		} elseif (get_filter_request_var('drp_action') == 4) { // archive
			print "<tr>
					<td class='topBoxAlt'>
						<p>" . __n('Click \'Continue\' to archive the following item.', 'Click \'Continue\' to archive following items.', cacti_sizeof($items_array), 'tags') . "</p>
						<div class='itemlist'><ul>$item_list</ul></div>
					</td>
				</tr>";

			$save_html = "<input class='cactiReturnTo' type='button' value='" . __esc('Cancel') . "'>&nbsp;<input type='submit' value='" . __esc('Continue') . "' title='" . __esc_n('Archive item', 'Archive items', cacti_sizeof($items_array)) . "'>";
		}
	} else {
		raise_message(40);
		header('Location: ' . htmlspecialchars(basename($_SERVER['PHP_SELF'])) . '?header=false');
		exit;
	}

	print "<tr>
		<td class='saveRow'>
			<input type='hidden' name='action' value='actions'>
			<input type='hidden' name='selected_items' value='" . serialize($items_array) . "'>
			<input type='hidden' name='drp_action' value='" . get_filter_request_var('drp_action') . "'>
			<input type='hidden' name='is_archive' value='" . (get_filter_request_var('is_archive') ? 1 : 0) . "'>
			$save_html
		</td>
	</tr>";

	html_end_box();

	form_end();

	bottom_footer();
}

/**
 * Validates and saves a single tag (description, color, target scope, and
 * associated device/graph/site) from the submitted edit form. Invoked from
 * this file's dispatcher when the request's 'action' is 'save'.
 *
 * @return void Redirects back to this page; does not return a value.
 *
 * @global array $tags_colors The plugin's valid tag color palette, used to
 *                             validate/default the submitted color.
 * @global array $tags_target The plugin's valid target-scope values, used
 *                             to validate the submitted target.
 */
function form_save(): void {
	global $tags_colors, $tags_target;

	if (isset_request_var('save_component')) {
		$save['id']          = get_filter_request_var('id');
		$save['description'] = form_input_validate(str_replace(["\r", "\n"], ' ', get_nfilter_request_var('description')), 'description', '', false, 3);

		$available_colors = $tags_colors;

		if (array_key_exists(get_nfilter_request_var('color'), $available_colors)) {
			$save['color'] = get_nfilter_request_var('color');
		} else {
			$save['color'] = array_key_first($available_colors);
		}

		if (!array_key_exists(get_nfilter_request_var('target'), $tags_target)) {
			$_SESSION['sess_error_fields']['target'] = 'target';
		} else {
			$save['target'] = get_nfilter_request_var('target');

			$resolved = plugin_tags_save_target_fields(
				$save['target'],
				(int) get_filter_request_var('host_id'),
				(int) get_filter_request_var('graph_id'),
				(int) get_filter_request_var('site_id')
			);

			if ($resolved['denied'] !== '') {
				plugin_tags_save_denied($resolved['denied']);
			}

			$save = array_merge($save, $resolved['fields']);

			foreach ($resolved['errors'] as $field) {
				$_SESSION['sess_error_fields'][$field] = $field;
			}
		}

		$save['tag_time']     = strtotime(get_nfilter_request_var('tag_time'));

		if (isset_request_var('enabled')) {
			$save['enabled'] = 'on';
		} else {
			$save['enabled'] = '';
		}

		if ($save['id'] > 0 && isset($_SESSION['sess_error_fields']) && cacti_sizeof($_SESSION['sess_error_fields'])) {
			foreach ($_SESSION['sess_error_fields'] as $item) {
				unset($save[$item], $_SESSION['sess_error_fields'][$item]);
			}
			clear_messages();
		}

		if (!is_error_message()) {
			$saved_id = sql_save($save, 'plugin_tags_event');

			if ($saved_id) {
				raise_message(1);
			} else {
				raise_message(2);
			}
		}

		if (is_error_message()) {
			header('Location: ' . htmlspecialchars(basename($_SERVER['PHP_SELF'])) . '?header=false&action=edit&id=' . get_nfilter_request_var('id'));
		} else {
			header('Location: ' . htmlspecialchars(basename($_SERVER['PHP_SELF'])) . '?header=false');
		}
	}
	exit;
}

/**
 * Tells the user that they may not use that device or graph.
 *
 * @return void
 */
function plugin_tags_raise_denied(): void {
	raise_message('tags_target_denied', __('You are not permitted to tag that device or graph.', 'tags'), MESSAGE_LEVEL_ERROR);
}

/**
 * Stops a tag save because the user may not view the chosen device or
 * graph. Unlike an ordinary field error, which form_save() drops for an
 * existing tag so the rest of the tag still saves, a denied target must
 * not save anything. Called from form_save().
 *
 * @param string $field The denied form field ('host_id' or 'graph_id').
 *
 * @return never Redirects back to the edit form and exits.
 */
function plugin_tags_save_denied(string $field): never {
	$_SESSION['sess_error_fields'][$field] = $field;

	plugin_tags_raise_denied();

	header('Location: ' . htmlspecialchars(basename($_SERVER['PHP_SELF'])) . '?header=false&action=edit&id=' . get_filter_request_var('id'));
	exit;
}

/**
 * Renders the add/edit form for a single tag, pre-populating its fields
 * (and resolving the display name of its associated device/graph/site)
 * when editing an existing tag. Invoked from this file's dispatcher when
 * the request's 'action' is 'edit'.
 *
 * @return void Outputs the edit form HTML directly.
 *
 * @global array $tags_fields The edit form's field definitions, populated
 *                             here with the tag's current values.
 * @global array $tags_colors The plugin's valid tag color palette, used to
 *                             populate the color field's options.
 */
function tags_edit(): void {
	global $tags_fields, $tags_colors;

	// ================= input validation =================
	get_filter_request_var('id');
	// ====================================================

	if (isset_request_var('id')) {
		$data = db_fetch_row_prepared('SELECT *
			FROM plugin_tags_event
			WHERE id = ?',
			[get_filter_request_var('id')]);
		$data = is_array($data) ? plugin_tags_used_ids($data) : [];

		foreach (['host_id' => 'device', 'graph_id' => 'graph', 'site_id' => 'site'] as $column => $kind) {
			if (isset($data[$column]) && plugin_tags_viewable_id($kind, (int) $data[$column]) <= 0) {
				$data[$column] = '';
			}
		}

		$header_label = __('Tag [edit: %s]', html_escape($data['description'] ?? __('Not Found', 'tags')), 'tags');

		$tags_fields['color']['array'] = $tags_colors;
	} else {
		$data                          = [];
		$header_label                  = __('Tag [new]', 'tags');
		$tags_fields['color']['array'] = $tags_colors;
	}

	$tags_fields['host_id']['id'] = $data['host_id'] ?? '';

	// The classic theme and the autocomplete-off setting render these as full
	// select lists, so limit them to what the user may see.
	if (get_selected_theme() == 'classic' || read_config_option('autocomplete') > 0) {
		plugin_tags_limit_edit_lists();
	}

	if (isset($data['host_id']) && $data['host_id'] > 0) {
		$tags_fields['host_id']['value'] = db_fetch_cell_prepared('SELECT description FROM host WHERE id = ?', [$data['host_id']]);
	}

	$tags_fields['graph_id']['id'] = $data['graph_id'] ?? '';

	if (isset($data['graph_id']) && $data['graph_id'] > 0) {
		$tags_fields['graph_id']['value'] = db_fetch_cell_prepared('SELECT title_cache
			FROM graph_templates_graph
			WHERE local_graph_id = ?',
			[$data['graph_id']]);
	}

	$tags_fields['site_id']['id'] = $data['site_id'] ?? '';

	if (isset($data['site_id']) && $data['site_id'] > 0) {
		$tags_fields['site_id']['value'] = db_fetch_cell_prepared('SELECT name FROM sites WHERE id = ?', [$data['site_id']]);
	}

	// I don't know why it doesn't work in arrays.php
	if (isset($data['tag_time']) && $data['tag_time'] > 0) {
		$tags_fields['tag_time']['value'] = date('Y-m-d H:i',$data['tag_time']);
	}

	form_start(htmlspecialchars(basename($_SERVER['PHP_SELF'])));

	html_start_box($header_label, '100%', true, 3, 'center', '');

	draw_edit_form(
		[
			'config' => ['no_form_tag' => true],
			'fields' => inject_form_variables($tags_fields, $data)
		]
	);

	form_hidden_box('save_component', '1', '');

	html_end_box(true, true);

	form_save_button(htmlspecialchars(basename($_SERVER['PHP_SELF'])));
	?>
	<script type='text/javascript' <?php print plugin_tags_csp_nonce(); ?>>

	var dateOpen = false;

	$(function() {

		setTag();

		$('#tag_time').after('<i id="tagTime" class="calendar fa fa-calendar" title="<?php print __esc('Start Date/Time Selector', 'tags'); ?>"></i>');

		$('#tagTime').click(function() {
			if (dateOpen) {
				dateOpen = false;
				$('#tag_time').datetimepicker('hide');
			} else {
				dateOpen = true;
				$('#tag_time').datetimepicker('show');
			}
		});

		$('#tag_time').datetimepicker({
			minuteGrid: 10,
			stepMinute: 1,
			showAnim: 'slideDown',
			numberOfMonths: 1,
			timeFormat: 'HH:mm',
			dateFormat: 'yy-mm-dd',
			showButtonPanel: false
		});
	});

	function setTag() {
		var target_type = $('#target').val();

		$('#row_host_id').hide();
		$('#row_graph_id').hide();
		$('#row_site_id').hide();

		if (target_type == 'device') {
			$('#row_host_id').show();
		}

		if (target_type == 'graph') {
			$('#row_graph_id').show();
		}

		if (target_type == 'site') {
			$('#row_site_id').show();
		}
	}
	</script>

<?php
}

/**
 * Validates and persists (in session) the Tags list's filter request
 * variables (timespan, rows, page, filter, sort, target, type). Called
 * from tags_list() before the list is queried.
 *
 * @return void
 */
function request_validation(): void {
	$filters = [
		'tag_timespan' => [
			'filter'  => FILTER_VALIDATE_INT,
			'pageset' => true,
			'default' => '-1'
			],
		'rows' => [
			'filter'  => FILTER_VALIDATE_INT,
			'pageset' => true,
			'default' => '-1'
			],
		'page' => [
			'filter'  => FILTER_VALIDATE_INT,
			'default' => '1'
			],
		'filter' => [
			'filter'  => FILTER_CALLBACK,
			'pageset' => true,
			'default' => '',
			'options' => ['options' => 'sanitize_search_string']
			],
		'sort_column' => [
			'filter'  => FILTER_CALLBACK,
			'default' => 'tag_time',
			'options' => ['options' => 'sanitize_search_string']
			],
		'sort_direction' => [
			'filter'  => FILTER_CALLBACK,
			'default' => 'ASC',
			'options' => ['options' => 'sanitize_search_string']
			],
		'target' => [
			'filter'  => FILTER_CALLBACK,
			'options' => ['options' => 'sanitize_search_string'],
			'default' => '-1'
			],
		'type' => [
			'filter'  => FILTER_CALLBACK,
			'options' => ['options' => 'sanitize_search_string'],
			'default' => '-1'
			],
	];

	validate_store_request_vars($filters, 'sess_tags_event');
}

/**
 * Renders the main Tags list page: validates the stored filters, draws the
 * filter toolbar, queries the active (or archived) tag events matching the
 * selected device/target/type/time-range filters, and prints the
 * paginated, sortable results table. Invoked from this file's dispatcher
 * for the default (no 'action') request.
 *
 * @return void|bool Outputs the list page HTML directly; returns true
 *                   early (printing a configuration notice instead) when
 *                   filtering by the 'primary' target with no primary
 *                   device configured.
 *
 * @global array $config             Cacti global configuration array;
 *                                    used to load timespan_settings.php.
 * @global array $tags_actions_menu  Map of bulk-action ids to their
 *                                    display labels, used to populate the
 *                                    actions dropdown.
 * @global array $tags_colors        The plugin's tag color palette, used
 *                                    to render each row's color swatch.
 * @global array $tags_target        Map of target-scope values to display
 *                                    labels, used to render each row's
 *                                    target column.
 * @global array $tags_type          Reserved/declared for parity with
 *                                    other list-page functions; not used
 *                                    directly here.
 */
function tags_list() {
	global $config, $tags_actions_menu, $tags_colors, $tags_target, $tags_type, $tags_can_manage;

	$sql_table = 'plugin_tags_event';

	if (get_filter_request_var('archive')) {
		$sql_table = 'plugin_tags_event_archive';
	}

	include_once($config['base_path'] . '/lib/timespan_settings.php');

	request_validation();

	$sql_where = '';

	if (get_filter_request_var('rows') == '-1') {
		$rows = read_config_option('num_rows_table');
	} else {
		$rows = get_filter_request_var('rows');
	}

	$rows = max(1, (int) $rows);
	$page = max(1, (int) get_request_var('page'));

	[$sql_conditions, $sql_params] = plugin_tags_list_sql_where($sql_table, $tags_target);

	if (get_filter_request_var('tag_timespan') >= GT_CUSTOM) {
		$graph_start = (int) get_current_graph_start();
		$graph_end   = (int) get_current_graph_end();

		if ($graph_start > 0 && $graph_end >= $graph_start) {
			$sql_conditions[] = "$sql_table.tag_time BETWEEN ? AND ?";
			$sql_params[]     = $graph_start;
			$sql_params[]     = $graph_end;
		}
	}

	[$visible_conditions, $visible_params] = plugin_tags_visible_sql($sql_table);

	$sql_conditions = array_merge($sql_conditions, $visible_conditions);
	$sql_params     = array_merge($sql_params, $visible_params);

	if (cacti_sizeof($sql_conditions)) {
		$sql_where = 'WHERE ' . implode(' AND ', $sql_conditions);
	}

	tags_filter();

	$primary = (int) read_config_option('tags_primary_device');

	if (get_nfilter_request_var('target') == 'primary' && $primary == 0) {
		print __('You have to set primary device in Console - Configuration - Settings - Tags', 'tags');

		return true;
	}

	$sql_order = plugin_tags_list_sql_order($sql_table);
	$sql_limit = ' LIMIT ' . ($rows * ($page - 1)) . ',' . $rows;

	$total_rows = db_fetch_cell_prepared("SELECT COUNT(*)
		FROM $sql_table
		$sql_where",
		$sql_params);

	// outer is used for target=all
	$result = db_fetch_assoc_prepared("SELECT $sql_table.*, host.description AS host_description
		FROM $sql_table
		LEFT OUTER JOIN host
		ON host.id = $sql_table.host_id
		AND $sql_table.target IN ('device', 'graph', 'primary')
		$sql_where
		$sql_order
		$sql_limit",
		$sql_params);

	$display_text = [
		'description' => [
			'display' => __('Description', 'tags'),
			'sort'    => 'ASC'
		],
		'tag_time' => [
			'display' => __('Tag time', 'tags'),
			'sort'    => 'ASC'
		],
		'target' => [
			'display' => __('Target', 'tags'),
			'sort'    => 'ASC'
		],
		'host_id' => [
			'display' => __('Device', 'tags'),
			'sort'    => 'ASC'
		],
		'graph_id' => [
			'display' => __('Graph', 'tags'),
			'sort'    => 'ASC'
		],
		'site_id' => [
			'display' => __('Site', 'tags'),
			'sort'    => 'ASC'
		],
		'type' => [
			'display' => __('Automatic', 'tags'),
			'sort'    => 'ASC'
		],
	];

	$columns = cacti_sizeof($display_text);

	$nav = html_nav_bar(htmlspecialchars(basename($_SERVER['PHP_SELF'])) . '?filter=' . urlencode((string) get_request_var('filter')) . '&archive=' . (get_filter_request_var('archive') ? 1 : 0), MAX_DISPLAY_PAGES, $page, $rows, $total_rows, $columns, __('Tags', 'tags'), 'page', 'main');

	form_start(htmlspecialchars(basename($_SERVER['PHP_SELF'])), 'chk');

	print $nav;

	html_start_box('', '100%', false, 3, 'center', '');

	html_header_sort_checkbox($display_text, get_request_var('sort_column'), get_request_var('sort_direction'), false);

	if (cacti_sizeof($result)) {
		foreach ($result as $row) {
			if (array_key_exists($row['color'], $tags_colors)) {
				$color = $tags_colors[$row['color']];
			} else {
				$color = '999999';
			}

			// an id left over from an earlier target is not part of this tag
			$row             = plugin_tags_used_ids($row);
			$row['host_id']  = $row['host_id'] > 0 ? $row['host_id'] : '-';
			$row['graph_id'] = $row['graph_id'] > 0 ? $row['graph_id'] : '-';
			$row['site_id']  = $row['site_id'] > 0 ? $row['site_id'] : '-';

			$row['type']  = tags_is_automatic_type($row['type']) ? __('Yes', 'tags') : __('No', 'tags');

			form_alternate_row('line' . $row['id'], false, $row['enabled']);

			if ($tags_can_manage) {
				$description = "<a class='linkEditMain' href='" . html_escape(htmlspecialchars(basename($_SERVER['PHP_SELF'])) . '?header=false&action=edit&id=' . $row['id']) . "'>" . html_escape($row['description']) . '</a>';
			} else {
				$description = html_escape($row['description']);
			}

			form_selectable_cell("<span class='color-box' style='--tagcolor: " . htmlspecialchars($color) . "'></span>" . $description, $row['id']);
			form_selectable_cell(date('Y-m-d H:i', $row['tag_time']), $row['id']);
			form_selectable_cell($tags_target[$row['target']], $row['id']);
			form_selectable_cell(html_escape($row['host_description'] ?? ''), $row['id']);
			form_selectable_cell($row['graph_id'], $row['id']);
			form_selectable_cell($row['site_id'], $row['id']);
			form_selectable_cell($row['type'], $row['id']);
			form_checkbox_cell($row['description'], $row['id']);

			form_end_row();
		}
	} else {
		print "<tr class='tableRow'><td colspan='" . $columns . "'><em>" . __('Empty', 'tags') . "</em></td></tr>\n";
	}

	html_end_box(false);

	if (cacti_sizeof($result)) {
		print $nav;
	}

	if ($tags_can_manage) {
		if (get_filter_request_var('archive')) {
			draw_actions_dropdown(array_slice($tags_actions_menu, 0, 1, true), 1);
		} else {
			draw_actions_dropdown($tags_actions_menu, 1);
		}
	}

	print "<input type='hidden' name='is_archive' value='" . (get_nfilter_request_var('archive') ? 1 : 0) . "'>";

	form_end();
}

/**
 * Draws the Tags list's filter toolbar (search box, target/type/timespan
 * selectors, rows-per-page selector) and the client-side JS/date pickers
 * that drive it. Called from tags_list() before the list table itself is
 * rendered.
 *
 * @return void Outputs HTML and JavaScript directly.
 *
 * @global array $item_rows        Rows-per-page options offered by Cacti
 *                                  core, used to populate the 'rows'
 *                                  select list.
 * @global array $tags_target      Map of target-scope values to display
 *                                  labels, used to populate the target
 *                                  filter.
 * @global array $tags_type        Map of type values to display labels,
 *                                  used to populate the type filter.
 * @global array $graph_timespans  Cacti's predefined graph timespan
 *                                  options, used to populate the timespan
 *                                  selector.
 */
function tags_filter(): void {
	global $item_rows, $tags_target, $tags_type, $graph_timespans, $tags_can_manage;

	if (get_filter_request_var('host_id')) {
		$host_id = get_filter_request_var('host_id');
	} elseif (isset($_SESSION['plugin_uptime_host_id'])) {
		$host_id = $_SESSION['plugin_uptime_host_id'];
	} else {
		$host_id = -1;
	}

	// the filter prints the name of the device it is given, and reads the
	// request variable itself when that is -1
	$host_id = plugin_tags_viewable_id('device', (int) $host_id);

	if ($host_id == -1) {
		set_request_var('host_id', '-1');
	}

	html_start_box(__('Tags Management', 'tags') , '100%', false, 3, 'center', $tags_can_manage ? htmlspecialchars(basename($_SERVER['PHP_SELF'])) . '?action=edit' : '');

	?>
	<tr class='even'>
		<td>
		<form id='form_tags_item' action='<?php print htmlspecialchars(basename($_SERVER['PHP_SELF'])); ?>'>
			<table class='filterTable'>
				<tr>
					<?php
						html_host_filter($host_id, 'applyFilter', '', false, true);
	?>
					<td>
						<?php print __('Search', 'tags'); ?>
					</td>
					<td>
						<input type='text' class='ui-state-default ui-corner-all' id='filter' name='filter' size='20' value='<?php print html_escape_request_var('filter'); ?>'>
					</td>
					<td>
					<?php print __('Target', 'tags'); ?>
					</td>
					<td>
						<select id='target'>
						<?php
		print "<option value='-1'" . (get_request_var('target') == -1 ? ' selected' : '') . '>' . __('Any', 'tags') . '</option>';

	if (cacti_sizeof($tags_target)) {
		foreach ($tags_target as $key => $value) {
			print "<option value='" . $key . "'";

			if (get_request_var('target') == $key) {
				print ' selected';
			} print '>' . htmlspecialchars($value) . '</option>';
		}
	}
	?>
					</select>
					</td>
					<td>
					<?php print __('Type', 'tags'); ?>
					</td>
					<td>
						<select id='type'>
						<?php
	print "<option value='-1'" . (get_request_var('type') == -1 ? ' selected' : '') . '>' . __('Any', 'tags') . '</option>';

	if (cacti_sizeof($tags_type)) {
		foreach ($tags_type as $key => $value) {
			print "<option value='" . $key . "'";

			if (get_request_var('type') == $key) {
				print ' selected';
			} print '>' . htmlspecialchars($value) . '</option>';
		}
	}
	?>
					</select>
					</td>
					<td>
					<?php print __('Tags', 'tags'); ?>
					</td>
					<td>
						<select id='rows'>
						<?php
	print "<option value='-1'" . (get_request_var('rows') == -1 ? ' selected' : '') . '>' . __('Default', 'tags') . '</option>';

	if (cacti_sizeof($item_rows)) {
		foreach ($item_rows as $key => $value) {
			print "<option value='" . $key . "'";

			if (get_request_var('rows') == $key) {
				print ' selected';
			} print '>' . htmlspecialchars($value) . '</option>';
		}
	}
	?>
					</select>
					</td>
					<td>
					<input id="archive" type="checkbox" name="archive" value="1" class="ui-state-default ui-corner-all"
					<?php print(get_filter_request_var('archive') ? 'checked="checked"' : ''); ?>> Archive
					</td>
					<td>
						<span class='nowrap'>
							<input type='button' class='ui-button ui-corner-all ui-widget' id='refresh' value='<?php print __esc('Go'); ?>' title='<?php print __esc('Set/Refresh Filters', 'tags'); ?>'>
							<input type='button' class='ui-button ui-corner-all ui-widget' id='clear' value='<?php print __esc('Clear'); ?>' title='<?php print __esc('Clear Filters', 'tags'); ?>'>
						</span>
					</td>

				</tr>
			</table>
		</td>
	</tr>
	<tr class='even noprint'>
		<td class='noprint'>
			<table class='filterTable'>
				<tr id='timespan'>
					<td>
						<?php print __('Presets'); ?>
					</td>
					<td>
						<select id='predefined_timespan'>
							<?php
		$display_timespans = [
			-1        => __('Any'),
			GT_CUSTOM => __('Custom'),
		] + $graph_timespans;
	$start_val = 0;
	$end_val   = cacti_sizeof($display_timespans);

	if (cacti_sizeof($display_timespans)) {
		foreach ($display_timespans as $value => $text) {
			print "<option value='$value'";

			if (get_filter_request_var('tag_timespan') == $value) {
				print ' selected';
			} print '>' . html_escape($text) . '</option>';
		}
	}
	?>
						</select>
					</td>
					<td>
						<label for='date1'><?php print __('From'); ?></label>
					</td>
					<td>
						<span>

							<input type='text' class='ui-state-default ui-corner-all' id='date1' size='18' value='<?php print html_escape($_SESSION['sess_current_date1'] ?? ''); ?>'>
							<i id='startDate' class='calendar fa fa-calendar' title='<?php print __esc('Start Date Selector'); ?>'></i>
						</span>
					</td>
					<td>
						<label for='date2'><?php print __('To'); ?></label>
					</td>
					<td>
						<span>
							<input type='text' class='ui-state-default ui-corner-all' id='date2' size='18' value='<?php print html_escape($_SESSION['sess_current_date2'] ?? ''); ?>'>
							<i id='endDate' class='calendar fa fa-calendar' title='<?php print __esc('End Date Selector'); ?>'></i>
						</span>
					</td>
				</tr>
			</table>
		</td>
	</tr>

<?php
	html_end_box();
	?>
	</form>
	<script type='text/javascript' <?php print plugin_tags_csp_nonce(); ?>>

		var graph_start     = <?php print get_current_graph_start(); ?>;
		var graph_end       = <?php print get_current_graph_end(); ?>;
		var graphPage       = 'tags.php';
		var date1Open       = false;
		var date2Open       = false;

		function setCustomTimespan() {
			var preset = $('#predefined_timespan');

			preset.val(<?php print GT_CUSTOM; ?>);

			if (preset.data('ui-selectmenu')) {
				preset.selectmenu('refresh');
			}
		}

		function applyFilter() {
			if ($('#archive').is(':checked')) {
				var archive = 1;
			} else {
				var archive = 0;
			}

			strURL  = '<?php print htmlspecialchars(basename($_SERVER['PHP_SELF'])); ?>?header=false';
			strURL += '&host_id=' + $('#host_id').val();
			strURL += '&filter=' + encodeURIComponent($('#filter').val());
			strURL += '&rows=' + $('#rows').val();
			strURL += '&target=' + $('#target').val();
			strURL += '&archive=' + archive;
			strURL += '&type=' + $('#type').val();
			strURL += '&tag_timespan=' + $('#predefined_timespan').val();

			if ($('#predefined_timespan').val() >= 0) {
				strURL += '&predefined_timespan=' + $('#predefined_timespan').val();

				if ($('#predefined_timespan').val() == <?php print GT_CUSTOM; ?>) {
					strURL += '&date1=' + encodeURIComponent($('#date1').val());
					strURL += '&date2=' + encodeURIComponent($('#date2').val());
				}
			}
			loadPageNoHeader(strURL);
		}

		function clearFilter() {
			strURL = '<?php print htmlspecialchars(basename($_SERVER['PHP_SELF'])); ?>?clear=1&header=false';
			loadPageNoHeader(strURL);
		}

		$(function() {
			$('#rows').change(function() {
				applyFilter();
			});

			$('#target').change(function() {
				applyFilter();
			});

			$('#type').change(function() {
				applyFilter();
			});

			$('#archive').click(function() {
				applyFilter();
			});

			$('#refresh').click(function() {
				applyFilter();
			});

			$('#clear').click(function() {
				clearFilter();
			});

			$('#form_tags_item').submit(function(event) {
				event.preventDefault();
				applyFilter();
			});

			$('#startDate').on('click', function() {
				if (date1Open) {
					date1Open = false;
					$('#date1').datetimepicker('hide');
				} else {
					date1Open = true;
					$('#date1').datetimepicker('show');
				}
			});

			$('#endDate').on('click', function() {
				if (date2Open) {
					date2Open = false;
					$('#date2').datetimepicker('hide');
				} else {
					date2Open = true;
					$('#date2').datetimepicker('show');
				}
			});

			$('#date1').datetimepicker({
				minuteGrid: 10,
				stepMinute: 1,
				showAnim: 'slideDown',
				numberOfMonths: 1,
				timeFormat: 'HH:mm',
				dateFormat: 'yy-mm-dd',
				showButtonPanel: false
			});

			$('#date2').datetimepicker({
				minuteGrid: 10,
				stepMinute: 1,
				showAnim: 'slideDown',
				numberOfMonths: 1,
				timeFormat: 'HH:mm',
				dateFormat: 'yy-mm-dd',
				showButtonPanel: false
			});

			$('#date1, #date2').on('change', function() {
				setCustomTimespan();
			});

			$('#predefined_timespan').on('change', function() {
				applyFilter();
			});
		});
		</script>
<?php
}

/**
 * Returns Cacti sites matching an autocomplete search term as a JSON array,
 * for the site-selection field on the tag edit form. Invoked from this
 * file's dispatcher when the request's 'action' is 'ajax_sites'.
 *
 * @return array|null Empty array (returned, not printed) for an
 *                    unauthorized user; otherwise prints the matching
 *                    sites as JSON and returns null (falls off the end
 *                    of the function without an explicit return).
 */
function tags_get_ajax_sites(): ?array {
	$user_id = $_SESSION['sess_user_id'];

	if (!auth_valid_user($user_id)) {
		return [];
	}

	$return     = [];
	$sql_where  = [];
	$sql_params = [];

	if (!isempty_request_var('site_id')) {
		$sql_where[]  = 'id = ?';
		$sql_params[] = get_filter_request_var('site_id');
	}

	$term = get_filter_request_var('term', FILTER_CALLBACK, ['options' => 'sanitize_search_string']);

	if ($term != '') {
		$sql_where[] = '(name LIKE ? OR city LIKE ? OR country LIKE ?)';
		array_push($sql_params, "%$term%", "%$term%", "%$term%");
	}

	$sites = db_fetch_assoc_prepared('SELECT id, name
		FROM sites
		' . (cacti_sizeof($sql_where) ? 'WHERE ' . implode(' AND ', $sql_where) : '') . '
		ORDER BY name',
		$sql_params);

	if (cacti_sizeof($sites)) {
		foreach ($sites as $site) {
			$return[] = ['label' => html_escape($site['name']),
			'value'              => html_escape($site['name']), 'id' => $site['id']];
		}
	}
	print json_encode($return);

	return null;
}

/**
 * Restricts the edit form's device and graph select lists to the devices
 * and graphs the current user is permitted to view. Called from
 * tags_edit() when those fields render as full select lists.
 *
 * @return void
 *
 * @global array $tags_fields The edit form's field definitions; the
 *                             host_id and graph_id 'sql' entries are
 *                             replaced here.
 */
function plugin_tags_limit_edit_lists(): void {
	global $tags_fields;

	// disabled ones included: without the tag's own device in the list, saving
	// would move the tag to another
	$device_ids = plugin_tags_allowed_ids(null, 'get_allowed_devices', 'h.id', 'id');

	$tags_fields['host_id']['sql'] = 'SELECT id, description AS name
		FROM host
		WHERE id IN (' . (cacti_sizeof($device_ids) ? implode(',', $device_ids) : '0') . ')
		ORDER BY description';

	$graph_ids = plugin_tags_allowed_ids(null, 'get_allowed_graphs', 'gl.id', 'local_graph_id');

	$tags_fields['graph_id']['sql'] = 'SELECT local_graph_id AS id, title_cache AS name
		FROM graph_templates_graph
		WHERE local_graph_id IN (' . (cacti_sizeof($graph_ids) ? implode(',', $graph_ids) : '0') . ')
		ORDER BY title_cache';
}
