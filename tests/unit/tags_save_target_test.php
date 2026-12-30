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
		->toBe(array('fields' => array('host_id' => 5, 'graph_id' => 0, 'site_id' => 0), 'errors' => array(), 'denied' => ''));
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
		->toBe(array('fields' => array('host_id' => 4, 'graph_id' => 9, 'site_id' => 0), 'errors' => array(), 'denied' => ''));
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

	expect(plugin_tags_save_target_fields('site', 5, 9, 3)['fields'])->toBe(array('site_id' => 3, 'host_id' => 0, 'graph_id' => 0));
	expect(plugin_tags_save_target_fields('all', 5, 9, 3)['fields'])->toBe(array('host_id' => 0, 'graph_id' => 0, 'site_id' => 0));
	// the primary target keeps the device id it has
	expect(plugin_tags_save_target_fields('primary', 5, 9, 3)['fields'])->toBe(array('graph_id' => 0, 'site_id' => 0));
});

it('saves a disabled device or graph the user may view', function () {
	$GLOBALS['__test_disabled_devices']             = array(5);
	$GLOBALS['__test_disabled_graphs']              = array(9);
	$GLOBALS['__test_db_fetch_cell_prepared_queue'] = array('5');

	expect(plugin_tags_save_target_fields('device', 5, 0, 0)['denied'])->toBe('')
		->and(plugin_tags_save_target_fields('graph', 0, 9, 0)['denied'])->toBe('');
});

if (!function_exists('test_released_get_allowed_devices')) {
	// releases before 1.2.32 have no hide_disabled argument
	function test_released_get_allowed_devices($sql_where = '', $sql_order = '', $sql_limit = '', &$total_rows = 0, $user_id = 0, $device_id = 0) {
		return test_allowed_rows('devices', 'id', $sql_where, true);
	}
}

if (!function_exists('auth_valid_user')) {
	function auth_valid_user($user) {
		return $GLOBALS['__test_valid_user'] ?? true;
	}

	function get_simple_device_perms($user) {
		return $GLOBALS['__test_simple_perms'] ?? true;
	}

	function get_simple_graph_perms($user) {
		return $GLOBALS['__test_simple_perms'] ?? true;
	}

	function read_user_setting($name, $default = false, $force = false, $user = 0) {
		return $GLOBALS['__test_user_settings'][$name] ?? $default;
	}

	function get_policies($user) {
		return array($user);
	}

	function get_policy_where($method, $policies, $sql_where) {
		return $sql_where . ' AND (policy of user ' . implode(',', $policies) . ')';
	}
}

it('looks up disabled devices and graphs under the user\'s policy', function (bool $graphs, bool $simple, string $filter) {
	$_SESSION['sess_user_id']        = 7;
	$GLOBALS['__test_simple_perms']  = $simple;
	$GLOBALS['__test_db_calls']      = array();
	test_set_config_option('auth_method', 1);
	$GLOBALS['__test_user_settings']['hide_disabled'] = 'on';

	plugin_tags_hidden_by_preference($ids = array(5, 6), $graphs);

	$sql = end($GLOBALS['__test_db_calls'])['sql'];

	expect($sql)->toContain("h.deleted = '' AND h.disabled = 'on' AND $filter IN (5, 6)")
		->and(str_contains($sql, 'policy of user 7'))->toBe(!$simple);
})->with(array(
	'devices, restricted' => array(false, false, 'h.id'),
	'devices, simple'     => array(false, true, 'h.id'),
	'graphs, restricted'  => array(true, false, 'gl.id'),
));

it('adds disabled devices for a release whose list function cannot include them', function () {
	$_SESSION['sess_user_id']       = 7;
	$GLOBALS['__test_simple_perms'] = true;
	$GLOBALS['__test_db_calls']     = array();
	test_set_config_option('auth_method', 1);
	$GLOBALS['__test_disabled_devices']              = array(6);
	$GLOBALS['__test_user_settings']['hide_disabled'] = 'on';

	expect(plugin_tags_allowed_ids(array(5, 6), 'test_released_get_allowed_devices', 'h.id', 'id'))->toBe(array(5))
		->and(array_column($GLOBALS['__test_db_calls'], 'fn'))->toContain('db_fetch_assoc');
});

it('looks nothing up when disabled devices are listed anyway or there is no user', function (string $setting, int $user, bool $valid) {
	$_SESSION['sess_user_id']       = $user;
	$GLOBALS['__test_valid_user']   = $valid;
	$GLOBALS['__test_db_calls']     = array();
	test_set_config_option('auth_method', 1);
	$GLOBALS['__test_user_settings']['hide_disabled'] = $setting;

	expect(plugin_tags_hidden_by_preference(array(5), false))->toBe(array())
		->and($GLOBALS['__test_db_calls'])->toBe(array());

	unset($GLOBALS['__test_valid_user']);
})->with(array(
	'preference off' => array('', 7, true),
	'no user'        => array('on', 0, true),
	'unknown user'   => array('on', 7, false),
));

it('gives an id back only when the user may view that device, graph or site', function (string $kind) {
	$GLOBALS['__test_denied_devices']               = array(5);
	$GLOBALS['__test_denied_graphs']                = array(5);
	// the site lookup: found, then not found
	$GLOBALS['__test_db_fetch_cell_prepared_queue'] = $kind === 'site' ? array('4', '') : array();

	expect(plugin_tags_viewable_id($kind, 4))->toBe(4)
		->and(plugin_tags_viewable_id($kind, 5))->toBe(-1)
		->and(plugin_tags_viewable_id($kind, 0))->toBe(0)
		->and(plugin_tags_viewable_id($kind, -1))->toBe(-1);
})->with(array('device', 'graph', 'site'));

it('blanks the ids a target does not use', function (string $target, array $left) {
	expect(plugin_tags_used_ids(array('target' => $target, 'host_id' => 1, 'graph_id' => 2, 'site_id' => 3)))
		->toBe(array('target' => $target, 'host_id' => $left[0], 'graph_id' => $left[1], 'site_id' => $left[2]));
})->with(array(
	'device'  => array('device', array(1, 0, 0)),
	'primary' => array('primary', array(1, 0, 0)),
	'graph'   => array('graph', array(1, 2, 0)),
	'site'    => array('site', array(0, 0, 3)),
	'all'     => array('all', array(0, 0, 0)),
));
