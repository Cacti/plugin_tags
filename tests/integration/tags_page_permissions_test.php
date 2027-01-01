<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDTool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * tags.php bulk actions run against the rows they change: tag 1 belongs to
 * device 102, which the user may not view, in the table the action writes,
 * and to the permitted device 101 in the other one. Tag 2 is permitted.
 */

$tag = fn (int $id, int $host_id, string $target = 'device') => array('id' => $id, 'target' => $target, 'host_id' => $host_id, 'graph_id' => 0);

$cases = array();

foreach (array(1 => 'delete', 2 => 'disable', 3 => 'enable', 4 => 'archive') as $action => $name) {
	foreach (array(0, 1) as $flag) {
		$cases["$name with is_archive=$flag"] = array($action, $flag);
	}
}

it('changes only permitted tags of the table the action writes', function (int $action, int $flag) use ($tag) {
	// archive always moves live tags
	$written = $flag && $action != 4 ? 'archive' : 'live';
	$other   = $written == 'live' ? 'archive' : 'live';

	$log = tags_test_page(array(
		'request'        => array('action' => 'actions', 'drp_action' => $action, 'is_archive' => $flag, 'selected_items' => serialize(array('1', '2'))),
		$written         => array($tag(1, 102), $tag(2, 101)),
		$other           => array($tag(1, 101), $tag(2, 101)),
		'devices'        => array(101, 102),
		'denied_devices' => array(102),
	));

	expect($log['executed'])->not->toBeEmpty();

	foreach ($log['executed'] as [$sql, $params]) {
		expect($params)->toBe(array(2))
			->and(str_contains($sql, 'plugin_tags_event_archive'))->toBe($written == 'archive' || $action == 4 && str_starts_with($sql, 'INSERT'));
	}
})->with($cases);

it('passes the permission parameters to the list and its row count', function () use ($tag) {
	$log = tags_test_page(array(
		'request'        => array('action' => '', 'rows' => 30),
		'live'           => array($tag(1, 102), $tag(2, 101)),
		'devices'        => array(101, 102),
		'denied_devices' => array(102),
	));

	expect($log['error'])->toBe('');

	$lists = array_values(array_filter($log['queries'], fn ($query) => str_contains($query[0], 'LEFT OUTER JOIN host') || str_contains($query[0], 'COUNT(*)')));

	expect($lists)->toHaveCount(2);

	foreach ($lists as [$sql, $params]) {
		expect($sql)->toContain('host_id IN (?)')
			->and($params)->toBe(array(102, 102));
	}
});

it('hides a primary tag of a device the user may not view', function () use ($tag) {
	$log = tags_test_page(array(
		'request'        => array('action' => 'actions', 'drp_action' => 1, 'selected_items' => serialize(array('1', '2'))),
		'live'           => array($tag(1, 102, 'primary'), $tag(2, 101)),
		'devices'        => array(101, 102),
		'denied_devices' => array(102),
	));

	expect(array_column($log['executed'], 1))->toBe(array(array(2)));
});

it('decides a tag of a removed graph by its device', function () use ($tag) {
	$orphan = array('graph_id' => 999) + $tag(1, 102, 'graph');

	$log = tags_test_page(array(
		'request'        => array('action' => 'actions', 'drp_action' => 1, 'selected_items' => serialize(array('1', '2'))),
		'live'           => array($orphan, $tag(2, 101)),
		'devices'        => array(101, 102),
		'graphs'         => array(),
		'denied_devices' => array(102),
	));

	expect(array_column($log['executed'], 1))->toBe(array(array(2)));
});

it('lets the user act on a tag of a disabled device they may view', function () use ($tag) {
	$log = tags_test_page(array(
		'request'          => array('action' => 'actions', 'drp_action' => 2, 'selected_items' => serialize(array('1'))),
		'live'             => array($tag(1, 101)),
		'devices'          => array(101),
		'disabled_devices' => array(101),
	));

	expect(array_column($log['executed'], 1))->toBe(array(array(1)));
});

it('offers a disabled device on the edit form, so that saving does not move the tag', function () {
	$log = tags_test_page(array(
		'request'          => array('action' => 'edit', 'id' => 0),
		// select lists instead of autocomplete fields
		'options'          => array('autocomplete' => 1),
		'devices'          => array(101),
		'disabled_devices' => array(101),
	));

	expect($log['error'])->toBe('')
		->and($log['form']['host_id']['sql'] ?? '')->toContain('WHERE id IN (101)');
});

it('lists every device the user may view on a release without the list argument', function () {
	$log = tags_test_page(array(
		'request'          => array('action' => 'edit', 'id' => 0),
		'options'          => array('autocomplete' => 1, 'auth_method' => 1),
		'old_core'         => true,
		'devices'          => array(101, 103),
		'disabled_devices' => array(103),
	));

	expect($log['error'])->toBe('')
		->and($log['form']['host_id']['sql'] ?? '')->toContain('WHERE id IN (101,103)');
});

it('neither opens nor saves a tag of a device the user may not view', function (string $action) use ($tag) {
	$log = tags_test_page(array(
		'request'        => array('action' => $action, 'id' => 1, 'save_component' => 1, 'description' => 'new', 'target' => 'all', 'tag_time' => '2026-01-01 00:00:00'),
		'live'           => array($tag(1, 102)),
		'devices'        => array(101, 102),
		'denied_devices' => array(102),
	));

	expect($log['saved'])->toBe(array())
		->and($log['form'] ?? null)->toBeNull()
		->and($log['messages'])->toBe(array('tags_target_denied'));
})->with(array('edit', 'save'));

it('saves a tag of a device the user may view', function () use ($tag) {
	$log = tags_test_page(array(
		'request' => array('action' => 'save', 'id' => 1, 'save_component' => 1, 'description' => 'new', 'target' => 'all', 'tag_time' => '2026-01-01 00:00:00'),
		'live'    => array($tag(1, 101)),
		'devices' => array(101),
	));

	expect($log['saved'])->toHaveCount(1);
});

it('names only permitted tags on the confirmation page', function () use ($tag) {
	$log = tags_test_page(array(
		'request'        => array('action' => 'actions', 'drp_action' => 1),
		'post'           => array('chk_1' => 'on', 'chk_2' => 'on'),
		'live'           => array($tag(1, 102), $tag(2, 101)),
		'devices'        => array(101, 102),
		'denied_devices' => array(102),
	));

	$named = array_values(array_filter($log['queries'], fn ($query) => str_starts_with($query[0], 'SELECT description')));

	expect(array_column($named, 1))->toBe(array(array(2)));
});

it('passes the device filter only a device the user may view', function (int $requested, int $uptime, array $denied, int $expected) {
	$log = tags_test_page(array(
		'request'        => array('action' => '') + ($requested ? array('host_id' => $requested) : array()),
		'session'        => $uptime ? array('plugin_uptime_host_id' => $uptime) : array(),
		'devices'        => array(101, 102),
		'denied_devices' => $denied,
	));

	expect($log['host_filter'])->toBe(array($expected, $expected));
})->with(array(
	// 999 does not exist, so Cacti's function does not return it either
	'not permitted'              => array(102, 0, array(102, 999), -1),
	'unknown'                    => array(999, 0, array(102, 999), -1),
	'permitted'                  => array(101, 0, array(102), 101),
	'every device permitted'     => array(102, 0, array(), 102),
	'remembered by the session'  => array(0, 102, array(102), -1),
));

it('names on the edit form only what the target of the tag uses', function (string $target, array $names) {
	$log = tags_test_page(array(
		'request' => array('action' => 'edit', 'id' => 1),
		'live'    => array(array('id' => 1, 'target' => $target, 'host_id' => 102, 'graph_id' => 9, 'site_id' => 7)),
		'devices' => array(102),
		'graphs'  => array(9),
	));

	expect($log['error'])->toBe('');

	$shown = array();

	foreach (array('host_id', 'graph_id', 'site_id') as $field) {
		$shown[$field] = $log['form'][$field]['value'] ?? '';
	}

	expect(array_values(array_filter($shown)))->toBe($names);
})->with(array(
	'device' => array('device', array('name of host 102')),
	'site'   => array('site', array('name of sites 7')),
	'all'    => array('all', array()),
	'graph'  => array('graph', array('name of host 102', 'name of graph_templates_graph 9')),
));

it('does not name a device the user may not view on the form of a graph they may', function () {
	$log = tags_test_page(array(
		'request'        => array('action' => 'edit', 'id' => 1),
		'live'           => array(array('id' => 1, 'target' => 'graph', 'host_id' => 102, 'graph_id' => 9, 'site_id' => 0)),
		'devices'        => array(102),
		'graphs'         => array(9),
		'denied_devices' => array(102),
	));

	expect($log['form']['host_id']['value'] ?? '')->toBe('')
		->and($log['form']['host_id']['id'] ?? null)->toBe('');
});

it('answers for a tag that does not exist as for one the user may not view', function (string $action) {
	$log = tags_test_page(array(
		'request' => array('action' => $action, 'id' => 999, 'save_component' => 1, 'description' => 'new', 'target' => 'all', 'tag_time' => '2026-01-01 00:00:00'),
		'live'    => array(),
	));

	expect($log['saved'])->toBe(array())
		->and($log['messages'])->toBe(array('tags_target_denied'));
})->with(array('edit', 'save'));
