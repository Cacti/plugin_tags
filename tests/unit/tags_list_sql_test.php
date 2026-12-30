<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDTool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Unit coverage for plugin_tags_list_sql_where() and plugin_tags_list_sql_order() in
 * include/functions.php, which build the Tags list query from request
 * filters using bound parameters and a whitelisted sort, and for the conditions
 * that limit the list and the bulk actions to what the user may view.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../include/functions.php';
});

beforeEach(function () {
	$GLOBALS['__test_request']                       = array();
	$GLOBALS['__test_denied_devices']                = array();
	$GLOBALS['__test_disabled_devices']             = array();
	$GLOBALS['__test_disabled_graphs']              = array();
	$GLOBALS['__test_denied_graphs']                 = array();
	$GLOBALS['__test_db_fetch_assoc_prepared_queue'] = array();
});

$targets = array('all' => 'All', 'device' => 'Device', 'primary' => 'Primary');

it('binds every filter value and qualifies columns with the archive table', function () use ($targets) {
	test_set_request(array(
		'host_id' => '7',
		'target'  => 'device',
		'type'    => 'manual',
		'filter'  => "x' OR 1=1 -- ",
	));

	[$where, $params] = plugin_tags_list_sql_where('plugin_tags_event_archive', $targets);

	expect($where)->toBe(array(
		'plugin_tags_event_archive.host_id = ?',
		'plugin_tags_event_archive.target = ?',
		'plugin_tags_event_archive.type = ?',
		'plugin_tags_event_archive.description LIKE ?',
	));
	expect($params)->toBe(array(7, 'device', 'manual', "%x' OR 1=1 --%"));
	expect(implode(' ', $where))->not->toContain('plugin_tags_event.');
});

it('ignores an unknown target and binds the automatic type pattern', function () use ($targets) {
	test_set_request(array('target' => 'all" OR "1"="1', 'type' => 'automatic'));

	[$where, $params] = plugin_tags_list_sql_where('plugin_tags_event', $targets);

	expect($where)->toBe(array('plugin_tags_event.type LIKE ?'));
	expect($params)->toBe(array('auto\\_%'));
});

it('sorts only by whitelisted columns and directions', function () {
	test_set_request(array('sort_column' => 'type', 'sort_direction' => 'desc'));
	expect(plugin_tags_list_sql_order('plugin_tags_event'))->toBe('ORDER BY plugin_tags_event.type DESC');

	test_set_request(array('sort_column' => 'host_id', 'sort_direction' => 'ASC'));
	expect(plugin_tags_list_sql_order('plugin_tags_event'))->toBe('ORDER BY host_description ASC');

	test_set_request(array('sort_column' => 'id`, (SELECT 1)', 'sort_direction' => 'ASC, SLEEP 5'));
	expect(plugin_tags_list_sql_order('plugin_tags_event_archive'))->toBe('ORDER BY plugin_tags_event_archive.tag_time ASC');
});

/*
 * The three reads plugin_tags_visible_sql() makes: the references in the tag
 * table, then which of those graphs and devices still exist.
 */
$references = function (): array {
	return array(
		array(
			array('target' => 'device', 'host_id' => '5', 'graph_id' => '0'),
			array('target' => 'graph', 'host_id' => '6', 'graph_id' => '9'),
			array('target' => 'primary', 'host_id' => '7', 'graph_id' => '0'),
			array('target' => 'device', 'host_id' => '0', 'graph_id' => '0'),
		),
		array(array('id' => '9')),
		array(array('id' => '5'), array('id' => '7')),
	);
};

it('adds no condition when the user may view every referenced device and graph', function () use ($references) {
	$GLOBALS['__test_db_fetch_assoc_prepared_queue'] = $references();

	expect(plugin_tags_visible_sql('plugin_tags_event'))->toBe(array(array(), array()));
});

it('excludes tags of devices and graphs the user may not view', function () use ($references) {
	$GLOBALS['__test_db_fetch_assoc_prepared_queue'] = $references();
	$GLOBALS['__test_denied_devices']                = array(5);
	$GLOBALS['__test_denied_graphs']                 = array(9);

	[$where, $params] = plugin_tags_visible_sql('plugin_tags_event_archive');

	expect($where)->toBe(array(
		"NOT (plugin_tags_event_archive.target = 'graph' AND plugin_tags_event_archive.graph_id IN (?))",
		"NOT (plugin_tags_event_archive.target IN ('device', 'primary') AND plugin_tags_event_archive.host_id IN (?))",
		"NOT (plugin_tags_event_archive.target = 'graph' AND plugin_tags_event_archive.host_id IN (?)"
			. ' AND NOT EXISTS (SELECT 1 FROM graph_local AS gl WHERE gl.id = plugin_tags_event_archive.graph_id))',
	));
	expect($params)->toBe(array(9, 5, 5));
});

it('reports the existing ids the user may not view', function () use ($references) {
	$GLOBALS['__test_db_fetch_assoc_prepared_queue'] = array_merge(
		$references(),
		// ids 1 and 2 exist, and only id 2 is visible; id 3 does not exist
		array(array(array('id' => '1'), array('id' => '2')), array(array('id' => '2')))
	);
	$GLOBALS['__test_denied_devices'] = array(5);

	expect(plugin_tags_hidden_ids('plugin_tags_event', array('1', '2', '3')))->toBe(array(1));
});

it('reports no hidden id for an empty selection', function () {
	expect(plugin_tags_hidden_ids('plugin_tags_event', array()))->toBe(array());
});

it('applies the permission conditions to the list, the edit form, save and the bulk actions', function () {
	$source = plugin_test_read_source('tags.php');

	expect($source)->toContain('plugin_tags_visible_sql($sql_table)')
		->and(substr_count($source, 'plugin_tags_hidden_ids('))->toBe(3);
});

it('adds no condition for an empty table or for references that no longer exist', function () {
	expect(plugin_tags_visible_sql('plugin_tags_event'))->toBe(array(array(), array()));

	$GLOBALS['__test_db_fetch_assoc_prepared_queue'] = array(
		array(array('target' => 'device', 'host_id' => '5', 'graph_id' => '0')),
		array(),
	);
	$GLOBALS['__test_denied_devices'] = array(5);

	expect(plugin_tags_visible_sql('plugin_tags_event'))->toBe(array(array(), array()));
});
