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

/*
 * plugin_tags_move_old_events() archives event ids in batches of 50. The ids
 * reach it from request data (form_actions) and the retention query, so each
 * one is forced to an int before it is bound.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../include/functions.php';
});

beforeEach(function () {
	$GLOBALS['__test_db_calls'] = array();
});

it('binds integer ids in one insert/delete pair for a short list', function () {
	plugin_tags_move_old_events(array('7', '8abc', 9));

	$calls = array_values(array_filter(
		$GLOBALS['__test_db_calls'],
		fn($call) => $call['fn'] === 'db_execute_prepared'
	));

	expect($calls)->toHaveCount(2)
		->and($calls[0]['sql'])->toContain('INSERT INTO plugin_tags_event_archive')
		->and($calls[0]['params'])->toBe(array(7, 8, 9))
		->and($calls[1]['sql'])->toContain('DELETE FROM plugin_tags_event')
		->and($calls[1]['params'])->toBe(array(7, 8, 9));
});

it('splits more than 50 ids into batches', function () {
	plugin_tags_move_old_events(range(1, 51));

	$calls = array_values(array_filter(
		$GLOBALS['__test_db_calls'],
		fn($call) => $call['fn'] === 'db_execute_prepared'
	));

	expect($calls)->toHaveCount(4)
		->and($calls[0]['params'])->toHaveCount(50)
		->and($calls[2]['params'])->toBe(array(51));
});
