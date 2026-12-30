<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDTool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Unit coverage for plugin_tags_save_target_fields() in
 * include/functions.php. A device or graph the user may not view must be
 * reported as denied, never as an ordinary field error, because form_save()
 * drops ordinary field errors for an existing tag and saves the rest.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../include/functions.php';
});

beforeEach(function () {
	$GLOBALS['__test_denied_devices']               = array();
	$GLOBALS['__test_disabled_devices']             = array();
	$GLOBALS['__test_disabled_graphs']              = array();
	$GLOBALS['__test_denied_graphs']                = array();
	$GLOBALS['__test_db_fetch_cell_prepared_queue'] = array();
});

it('saves a permitted device', function () {
	expect(plugin_tags_save_target_fields('device', 5, 0, 0))
		->toBe(array('fields' => array('host_id' => 5), 'errors' => array(), 'denied' => ''));
});

it('denies a device the user may not view, with nothing to save', function () {
	$GLOBALS['__test_denied_devices'] = array(5);

	expect(plugin_tags_save_target_fields('device', 5, 0, 0))
		->toBe(array('fields' => array(), 'errors' => array(), 'denied' => 'host_id'));
});

it('treats a missing device as an ordinary field error', function () {
	expect(plugin_tags_save_target_fields('device', 0, 0, 0))
		->toBe(array('fields' => array(), 'errors' => array('host_id'), 'denied' => ''));
});

it('saves a permitted graph with its device', function () {
	$GLOBALS['__test_db_fetch_cell_prepared_queue'] = array('4');

	expect(plugin_tags_save_target_fields('graph', 0, 9, 0))
		->toBe(array('fields' => array('host_id' => 4, 'graph_id' => 9), 'errors' => array(), 'denied' => ''));
});

it('denies a graph the user may not view, with nothing to save', function () {
	$GLOBALS['__test_db_fetch_cell_prepared_queue'] = array('4');
	$GLOBALS['__test_denied_graphs']                = array(9);

	expect(plugin_tags_save_target_fields('graph', 0, 9, 0))
		->toBe(array('fields' => array(), 'errors' => array(), 'denied' => 'graph_id'));
});

it('treats an unknown graph or site as an ordinary field error', function () {
	expect(plugin_tags_save_target_fields('graph', 0, 9, 0)['errors'])->toBe(array('graph_id'));
	expect(plugin_tags_save_target_fields('site', 0, 0, 3)['errors'])->toBe(array('site_id'));
});

it('saves a known site and clears device and graph for all', function () {
	$GLOBALS['__test_db_fetch_cell_prepared_queue'] = array('3');

	expect(plugin_tags_save_target_fields('site', 0, 0, 3)['fields'])->toBe(array('site_id' => 3));
	expect(plugin_tags_save_target_fields('all', 5, 9, 0)['fields'])->toBe(array('host_id' => 0, 'graph_id' => 0));
});

it('saves a disabled device or graph the user may view', function () {
	$GLOBALS['__test_disabled_devices']             = array(5);
	$GLOBALS['__test_disabled_graphs']              = array(9);
	$GLOBALS['__test_db_fetch_cell_prepared_queue'] = array('5');

	expect(plugin_tags_save_target_fields('device', 5, 0, 0)['denied'])->toBe('')
		->and(plugin_tags_save_target_fields('graph', 0, 9, 0)['denied'])->toBe('');
});
