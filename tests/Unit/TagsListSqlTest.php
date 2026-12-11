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
 * filters using bound parameters and a whitelisted sort.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../include/functions.php';
});

beforeEach(function () {
	$GLOBALS['__test_request'] = array();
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
