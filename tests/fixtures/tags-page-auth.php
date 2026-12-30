<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDTool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The stand-in for Cacti's include/auth.php when tags-page.php runs tags.php:
 * a small database made of the case's rows. The statements the page sends to
 * it are printed as JSON when the request ends.
 */

$GLOBALS['case'] = json_decode(TAGS_PAGE_CASE, true);
$GLOBALS['log']  = ['executed' => [], 'queries' => [], 'saved' => []];

ob_start();

register_shutdown_function(function () {
	while (ob_get_level()) {
		ob_end_clean();
	}

	print json_encode($GLOBALS['log'] + ['error' => error_get_last()['message'] ?? '']);
});

/** The rows of one tag table, from the case. */
function tags_page_rows(string $sql): array {
	return $GLOBALS['case'][str_contains($sql, 'plugin_tags_event_archive') ? 'archive' : 'live'] ?? [];
}

function db_fetch_assoc_prepared($sql, $params = []) {
	$GLOBALS['log']['queries'][] = [$sql, $params];
	$denied                      = $GLOBALS['case']['denied_devices'] ?? [];

	if (str_contains($sql, 'SELECT DISTINCT target')) {
		preg_match('/target IN \(([^)]*)\)/', $sql, $targets);

		return array_values(array_filter(tags_page_rows($sql), fn ($row) => str_contains($targets[1], "'" . $row['target'] . "'")));
	}

	if (preg_match('/^SELECT id FROM (host|graph_local) /', $sql)) {
		$existing = $GLOBALS['case'][str_contains($sql, 'graph_local') ? 'graphs' : 'devices'] ?? [];

		return array_map(fn ($id) => ['id' => $id], array_values(array_intersect($params, $existing)));
	}

	if (str_starts_with($sql, 'SELECT id FROM plugin_tags_event')) {
		$count = substr_count(strstr($sql, ' IN (') . ')', '?', 0, strpos(strstr($sql, ' IN ('), ')'));
		$ids   = array_slice($params, 0, $count);
		$rows  = array_filter(tags_page_rows($sql), fn ($row) => in_array($row['id'], $ids, true));

		if (str_contains($sql, 'NOT (')) {
			$rows = array_filter($rows, fn ($row) => !in_array($row['host_id'], $denied, true));
		}

		return array_values($rows);
	}

	// the list query: its parameters are what the test reads
	exit;
}

function db_execute_prepared($sql, $params = []) {
	$GLOBALS['log']['executed'][] = [$sql, $params];

	return true;
}

function db_fetch_cell_prepared($sql, $params = []) {
	$GLOBALS['log']['queries'][] = [$sql, $params];

	return str_contains($sql, 'COUNT(*)') ? 1 : '';
}

function sql_save($array, $table, $key = 'id') {
	$GLOBALS['log']['saved'][] = [$table, $array];

	return 1;
}

function api_plugin_user_realm_auth($file) {
	return true;
}

function set_default_action($default = '') {
	$GLOBALS['case']['request']['action'] ??= $default;
}

function sanitize_unserialize_selected_items($items) {
	return unserialize($items, ['allowed_classes' => false]);
}

function get_current_graph_start() {
	return 0;
}

function validate_store_request_vars($filters, $session = '') {
}

function read_user_setting($name, $default = false, $force = false, $user = 0) {
	return $default;
}

function html_host_filter() {
}

function html_escape_request_var() {
}

function plugin_tags_csp_nonce() {
}

function get_current_graph_end() {
}

function draw_edit_form($form) {
	$GLOBALS['log']['form'] = $form['fields'];
}

function get_selected_theme() {
}

function inject_form_variables($fields) {
	return $fields;
}

function form_hidden_box() {
}

function form_save_button() {
}

function top_header() {
}

function bottom_footer() {
}

function form_start() {
}

function form_end() {
}

function html_start_box() {
}

function html_end_box() {
}

function clear_messages() {
}

function __n($single, $plural, $count) {
	return $count == 1 ? $single : $plural;
}

function __esc_n($single, $plural, $count) {
	return $count == 1 ? $single : $plural;
}

require dirname(__DIR__) . '/bootstrap-unit.php';

$GLOBALS['config']['base_path'] = TAGS_PAGE_DIR;

$GLOBALS['__test_request']        = $GLOBALS['case']['request'];
$GLOBALS['__test_denied_devices'] = $GLOBALS['case']['denied_devices'] ?? [];

// the user has Cacti's hide_disabled setting on and these are disabled
$GLOBALS['__test_disabled_devices'] = $GLOBALS['case']['disabled_devices'] ?? [];
$GLOBALS['__test_all_devices']      = $GLOBALS['case']['devices'] ?? [];

foreach ($GLOBALS['case']['options'] ?? [] as $name => $value) {
	test_set_config_option($name, $value);
}

define('GT_CUSTOM', 1);
define('MAX_DISPLAY_PAGES', 21);

$GLOBALS['item_rows']       = [30 => '30'];
$GLOBALS['graph_timespans'] = [];

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['PHP_SELF']       = '/plugins/tags/tags.php';
