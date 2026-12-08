<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * Unit coverage for plugin_tags_device_remove(), the 'device_remove' hook.
 * Cacti passes it an array of device ids, from api_device_remove() and
 * api_device_remove_multi() alike, so the ids must be bound one by one.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../include/functions.php';
});

beforeEach(function () {
	$GLOBALS['__test_db_calls'] = [];
});

/**
 * The DELETE statements the hook ran, as [sql, params] pairs.
 *
 * @return array
 */
function tags_test_device_remove_deletes() {
	return array_values(array_map(function ($call) {
		return [$call['sql'], $call['params']];
	}, array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return $call['fn'] === 'db_execute_prepared' && stripos($call['sql'], 'DELETE FROM') !== false;
	})));
}

it('removes the tag rows of every device in the array Cacti passes', function () {
	$ids = [12, '15', 12];

	expect(plugin_tags_device_remove($ids))->toBe($ids);

	expect(tags_test_device_remove_deletes())->toBe([
		['DELETE FROM plugin_tags_event WHERE host_id IN (?, ?)', [12, 15]],
		['DELETE FROM plugin_tags_event_archive WHERE host_id IN (?, ?)', [12, 15]],
		['DELETE FROM plugin_tags_uptime WHERE host_id IN (?, ?)', [12, 15]],
	]);
});

it('binds every value as a scalar, never the array itself', function () {
	plugin_tags_device_remove([7]);

	foreach (tags_test_device_remove_deletes() as $delete) {
		expect($delete[1])->toBe([7]);
	}
});

it('still accepts a single device id', function () {
	expect(plugin_tags_device_remove(9))->toBe(9);

	expect(array_column(tags_test_device_remove_deletes(), 1))->toBe([[9], [9], [9]]);
});

it('ignores ids that are not positive integers and deletes nothing when none remain', function () {
	$ids = [0, -3, '4.5', '1e2', 'abc', null, [5], true, false, 6.0];

	expect(plugin_tags_device_remove($ids))->toBe($ids);
	expect(tags_test_device_remove_deletes())->toBe([]);

	plugin_tags_device_remove(['8', 'x', 0, true]);

	expect(array_column(tags_test_device_remove_deletes(), 1))->toBe([[8], [8], [8]]);
});
