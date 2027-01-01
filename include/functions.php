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
 | Cacti: The Complete RRDTool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | This code is designed, written, and maintained by the Cacti Group. See  |
 | about.php and/or the AUTHORS file for specific developer information.   |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/**
 * Checks whether selective plugin debugging is enabled for 'tags' via the
 * 'selective_plugin_debug' setting and updates the $debug flag used by
 * tags_debug(). Called once near the top of poller_tags.php's main flow.
 *
 * @return void
 *
 * @global bool $debug Set to true when debugging is enabled for this
 *                      plugin.
 */
function tags_check_debug(): void {
	global $debug;

	if (!$debug) {
		$plugin_debug = read_config_option('selective_plugin_debug');

		if (preg_match('/(^|[, ]+)(tags)($|[, ]+)/', $plugin_debug, $matches)) {
			$debug = (cacti_sizeof($matches) == 4 && $matches[2] == 'tags');
		}
	}
}

/**
 * Determines whether a tag event's type represents an automatically
 * generated tag (types prefixed 'auto_') as opposed to a manually created
 * one. Called from plugin_tags_rrd_graph_graph_options() while grouping
 * tags for the graph legend, and from tags.php's list view.
 *
 * @param string $type The tag event's type value.
 *
 * @return bool True for automatic event types.
 */
function tags_is_automatic_type($type): bool {
	return str_starts_with((string) $type, 'auto_');
}

/**
 * Builds the WHERE clause and its bound parameters for the Tags list from
 * the validated device, target, type and search filters. Every column is
 * qualified with $sql_table so the same clause works for the active and
 * the archive table, with or without the host join. Called from
 * tags_list() in tags.php.
 *
 * @param string $sql_table   'plugin_tags_event' or 'plugin_tags_event_archive'.
 * @param array  $tags_target Map of valid target values to display labels.
 *
 * @return array{0: array<int, string>, 1: array<int, mixed>} The WHERE
 *               conditions (to be joined with AND) and their parameters.
 */
function plugin_tags_list_sql_where(string $sql_table, array $tags_target): array {
	$sql_where  = [];
	$sql_params = [];

	$host_id = (int) get_filter_request_var('host_id');

	if ($host_id > 0) {
		$sql_where[]  = "$sql_table.host_id = ?";
		$sql_params[] = $host_id;
	}

	$target = (string) get_request_var('target');

	if (array_key_exists($target, $tags_target)) {
		$sql_where[]  = "$sql_table.target = ?";
		$sql_params[] = $target;
	}

	$type = (string) get_request_var('type');

	if ($type === 'automatic') {
		$sql_where[]  = "$sql_table.type LIKE ?";
		$sql_params[] = 'auto\\_%';
	} elseif ($type === 'manual') {
		$sql_where[]  = "$sql_table.type = ?";
		$sql_params[] = 'manual';
	}

	$filter = trim((string) get_request_var('filter'));

	if ($filter !== '') {
		$sql_where[]  = "$sql_table.description LIKE ?";
		$sql_params[] = '%' . $filter . '%';
	}

	return [$sql_where, $sql_params];
}

/**
 * Builds the ORDER BY clause for the Tags list from the requested sort
 * column and direction, accepting only the list's own sortable columns
 * and ASC/DESC so no request text reaches the SQL. Called from tags_list()
 * in tags.php.
 *
 * @param string $sql_table 'plugin_tags_event' or 'plugin_tags_event_archive'.
 *
 * @return string The ORDER BY clause.
 */
function plugin_tags_list_sql_order(string $sql_table): string {
	$columns = [
		'description' => "$sql_table.description",
		'tag_time'    => "$sql_table.tag_time",
		'target'      => "$sql_table.target",
		'host_id'     => 'host_description',
		'graph_id'    => "$sql_table.graph_id",
		'site_id'     => "$sql_table.site_id",
		'type'        => "$sql_table.type",
	];

	$column    = (string) get_request_var('sort_column');
	$direction = strtoupper((string) get_request_var('sort_direction')) === 'DESC' ? 'DESC' : 'ASC';
	$column    = $columns[$column] ?? $columns['tag_time'];

	return "ORDER BY $column $direction";
}

/**
 * Returns the disabled devices or graphs the current user may view but has
 * asked Cacti not to list (the hide_disabled preference). Releases before
 * 1.2.32 cannot be told to list them, so they are looked up here under the
 * same policy clause Cacti's own lists use.
 *
 * @param array<int, int>|null $ids    The ids to look among, or null for all.
 * @param bool                 $graphs Graph ids instead of device ids.
 *
 * @return array<int, int>
 */
function plugin_tags_hidden_by_preference(?array $ids, bool $graphs): array {
	$auth_method = read_config_option('auth_method');
	$user        = $auth_method > 0 ? (int) ($_SESSION['sess_user_id'] ?? 0) : 0;

	if (($auth_method > 0 && ($user <= 0 || !auth_valid_user($user))) ||
		read_user_setting('hide_disabled', false, false, $user) != 'on') {
		return [];
	}

	$sql_where = "WHERE h.deleted = '' AND h.disabled = 'on'";

	if ($ids !== null) {
		$column     = $graphs ? 'gl.id' : 'h.id';
		$sql_where .= " AND $column IN (" . implode(', ', array_map(intval(...), $ids)) . ')';
	}

	$simple = $graphs ? 'get_simple_graph_perms' : 'get_simple_device_perms';

	if ($auth_method > 0 && !$simple($user)) {
		$sql_where = get_policy_where((int) read_config_option('graph_auth_method'), get_policies($user), $sql_where);
	}

	if ($graphs) {
		$sql = "SELECT gl.id
			FROM graph_templates_graph AS gtg
			INNER JOIN graph_local AS gl
			ON gl.id = gtg.local_graph_id
			LEFT JOIN graph_templates AS gt
			ON gt.id = gl.graph_template_id
			LEFT JOIN host AS h
			ON h.id = gl.host_id
			$sql_where";
	} else {
		$sql = "SELECT DISTINCT h.id
			FROM host AS h
			LEFT JOIN graph_local AS gl
			ON h.id = gl.host_id
			LEFT JOIN graph_templates AS gt
			ON gt.id = gl.graph_template_id
			$sql_where";
	}

	return array_map(intval(...), array_column(db_fetch_assoc($sql), 'id'));
}

/**
 * Returns the devices or graphs the current user may view. Cacti's
 * hide_disabled preference only shortens lists, so it is left out: the last
 * argument does that from 1.2.32 on, and plugin_tags_hidden_by_preference()
 * covers the releases whose functions do not have it.
 *
 * @param array<int, int>|null $ids    The ids to look among, or null for all.
 * @param string               $lookup 'get_allowed_devices' or 'get_allowed_graphs'.
 * @param string               $alias  The id column in that function's query.
 * @param string               $id_key The id column in that function's result.
 *
 * @return array<int, int>
 */
function plugin_tags_allowed_ids(?array $ids, string $lookup, string $alias, string $id_key): array {
	$sql_where = $ids === null ? '' : "$alias IN (" . implode(', ', array_map(intval(...), $ids)) . ')';
	// -1 asks Cacti not to count the rows as well
	$total_rows = -1;
	$allowed    = $lookup($sql_where, '', '', $total_rows, 0, 0, false);
	$allowed    = array_map(intval(...), array_column($allowed, $id_key));

	if ((new ReflectionFunction($lookup))->getNumberOfParameters() < 7) {
		$allowed = array_values(array_unique(array_merge($allowed, plugin_tags_hidden_by_preference($ids, $id_key == 'local_graph_id'))));
	}

	return $allowed;
}

/**
 * The object id columns a kind of target uses.
 *
 * @return array<int, string>
 */
function plugin_tags_target_columns(string $target): array {
	return match ($target) {
		'device', 'primary' => ['host_id'],
		'graph'             => ['host_id', 'graph_id'],
		'site'              => ['site_id'],
		default             => [],
	};
}

/**
 * Blanks the ids of a tag row that its target does not use: a row can keep the
 * device or graph of an earlier target, which must not be shown.
 *
 * @param array<string, mixed> $tag A row of either tag table.
 *
 * @return array<string, mixed>
 */
function plugin_tags_used_ids(array $tag): array {
	foreach (array_diff(['host_id', 'graph_id', 'site_id'], plugin_tags_target_columns((string) ($tag['target'] ?? ''))) as $column) {
		$tag[$column] = 0;
	}

	return $tag;
}

/**
 * Decides which object id a page may show. Returns $id when the current user
 * may view that device, graph or site, and -1 for one they may not view or
 * that does not exist, so the two cannot be told apart. 0 and -1 (none and
 * any) pass. Cacti has no permission on sites: its site lists show them all.
 *
 * @param string $kind 'device', 'graph' or 'site'.
 */
function plugin_tags_viewable_id(string $kind, int $id): int {
	if ($id <= 0) {
		return $id;
	}

	$found = match ($kind) {
		'device' => plugin_tags_allowed_ids([$id], 'get_allowed_devices', 'h.id', 'id'),
		'graph'  => plugin_tags_allowed_ids([$id], 'get_allowed_graphs', 'gl.id', 'local_graph_id'),
		// 'site'
		default  => [(int) db_fetch_cell_prepared('SELECT id FROM sites WHERE id = ?', [$id])],
	};

	return in_array($id, $found, true) ? $id : -1;
}

/**
 * Returns which of the given devices or graphs exist but are not permitted
 * for the current user, asking once for the whole set. A device marked
 * deleted is permitted to nobody, as in every Cacti list, so its tags stay
 * hidden until the row is gone. Called from plugin_tags_visible_sql().
 *
 * @param array<int, int> $ids    The ids to check.
 * @param string          $table  'host' or 'graph_local'.
 * @param string          $lookup 'get_allowed_devices' or 'get_allowed_graphs'.
 * @param string          $alias  The id column in that function's query.
 * @param string          $id_key The id column in that function's result.
 *
 * @return array{0: array<int, int>, 1: array<int, int>} Existing and denied ids.
 */
function plugin_tags_denied_ids(array $ids, string $table, string $lookup, string $alias, string $id_key): array {
	$ids = array_values(array_unique(array_filter($ids)));

	if (!cacti_sizeof($ids)) {
		return [[], []];
	}

	$placeholders = implode(', ', array_fill(0, count($ids), '?'));
	$existing     = array_map(intval(...), array_column(db_fetch_assoc_prepared("SELECT id FROM $table WHERE id IN ($placeholders)", $ids), 'id'));

	if (!cacti_sizeof($existing)) {
		return [[], []];
	}

	return [$existing, array_values(array_diff($existing, plugin_tags_allowed_ids($existing, $lookup, $alias, $id_key)))];
}

/**
 * Builds the conditions that limit a tag table to what the current user may
 * view. A graph tag needs permission for its graph, or for its device when
 * the graph no longer exists. A device or primary device tag needs
 * permission for its device. Tags for all devices or a site are not
 * limited. The conditions go into the query itself so that the row count and
 * the paging match the rows shown. Called from tags_list() in tags.php and
 * from plugin_tags_hidden_ids().
 *
 * @param string $sql_table 'plugin_tags_event' or 'plugin_tags_event_archive'.
 *
 * @return array{0: array<int, string>, 1: array<int, int>} Conditions and parameters.
 */
function plugin_tags_visible_sql(string $sql_table): array {
	$references = db_fetch_assoc_prepared("SELECT DISTINCT target, host_id, IF(target = 'graph', graph_id, 0) AS graph_id
		FROM $sql_table
		WHERE target IN ('device', 'graph', 'primary')", []);

	$graph_ids = array_map(intval(...), array_column($references, 'graph_id'));

	[$graphs, $denied_graphs] = plugin_tags_denied_ids($graph_ids, 'graph_local', 'get_allowed_graphs', 'gl.id', 'local_graph_id');

	$host_ids = [];

	foreach ($references as $reference) {
		// an existing graph is decided by its own permission
		if ($reference['target'] != 'graph' || !in_array((int) $reference['graph_id'], $graphs, true)) {
			$host_ids[] = (int) $reference['host_id'];
		}
	}

	[, $denied_hosts] = plugin_tags_denied_ids($host_ids, 'host', 'get_allowed_devices', 'h.id', 'id');

	$sql_where  = [];
	$sql_params = [];

	if (cacti_sizeof($denied_graphs)) {
		$placeholders = implode(', ', array_fill(0, count($denied_graphs), '?'));
		$sql_where[]  = "NOT ($sql_table.target = 'graph' AND $sql_table.graph_id IN ($placeholders))";
		$sql_params   = array_merge($sql_params, $denied_graphs);
	}

	if (cacti_sizeof($denied_hosts)) {
		$placeholders = implode(', ', array_fill(0, count($denied_hosts), '?'));
		$sql_where[]  = "NOT ($sql_table.target IN ('device', 'primary') AND $sql_table.host_id IN ($placeholders))";
		$sql_where[]  = "NOT ($sql_table.target = 'graph' AND $sql_table.host_id IN ($placeholders)" .
			" AND NOT EXISTS (SELECT 1 FROM graph_local AS gl WHERE gl.id = $sql_table.graph_id))";
		$sql_params = array_merge($sql_params, $denied_hosts, $denied_hosts);
	}

	return [$sql_where, $sql_params];
}

/**
 * Returns which of the given tag ids the current user may not act on: the
 * ones they may not view and the ones that do not exist, alike. Called from
 * tags.php before a tag is edited, saved or changed by a bulk action.
 *
 * @param string $sql_table 'plugin_tags_event' or 'plugin_tags_event_archive'.
 * @param array  $ids       The tag ids to check.
 *
 * @return array<int, int> The ids the user may not act on.
 */
function plugin_tags_hidden_ids(string $sql_table, array $ids): array {
	$ids = array_values(array_map(intval(...), $ids));

	if (!cacti_sizeof($ids)) {
		return [];
	}

	[$sql_where, $sql_params] = plugin_tags_visible_sql($sql_table);

	$sql_id  = 'id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')';
	$visible = db_fetch_assoc_prepared("SELECT id FROM $sql_table WHERE " . implode(' AND ', array_merge([$sql_id], $sql_where)),
		array_merge($ids, $sql_params));

	return array_values(array_diff($ids, array_map(intval(...), array_column($visible, 'id'))));
}

/**
 * Works out the device, graph and site columns to save for a tag's
 * target, checking that the user may view the chosen device or graph.
 * A permission failure is reported separately from an ordinary field
 * error: form_save() in tags.php drops field errors for an existing tag
 * and saves the rest, but must save nothing when access is denied.
 *
 * @param string $target   The validated target ('all', 'device', 'graph', 'site' or 'primary').
 * @param int    $host_id  The requested device id.
 * @param int    $graph_id The requested graph id.
 * @param int    $site_id  The requested site id.
 *
 * @return array{fields: array<string, int>, errors: array<int, string>, denied: string}
 *               Columns to save, fields with ordinary errors, and the
 *               field whose device or graph was denied ('' when none).
 */
function plugin_tags_save_target_fields(string $target, int $host_id, int $graph_id, int $site_id): array {
	$result = ['fields' => [], 'errors' => [], 'denied' => ''];

	if ($target == 'all') {
		// every id is blanked below
	} elseif ($target == 'device') {
		if ($host_id > 0 && in_array($host_id, plugin_tags_allowed_ids([$host_id], 'get_allowed_devices', 'h.id', 'id'), true)) {
			$result['fields']['host_id'] = $host_id;
		} elseif ($host_id > 0) {
			$result['denied'] = 'host_id';
		} else {
			$result['errors'][] = 'host_id';
		}
	} elseif ($target == 'graph') {
		$graph_host_id = (int) db_fetch_cell_prepared('SELECT host_id FROM graph_local WHERE id = ?', [$graph_id]);

		if ($graph_host_id > 0 && in_array($graph_id, plugin_tags_allowed_ids([$graph_id], 'get_allowed_graphs', 'gl.id', 'local_graph_id'), true)) {
			$result['fields'] = ['host_id' => $graph_host_id, 'graph_id' => $graph_id];
		} elseif ($graph_host_id > 0) {
			$result['denied'] = 'graph_id';
		} else {
			$result['errors'][] = 'graph_id';
		}
	} elseif ($target == 'site') {
		$found_site_id = (int) db_fetch_cell_prepared('SELECT id FROM sites WHERE id = ?', [$site_id]);

		if ($found_site_id > 0) {
			$result['fields']['site_id'] = $found_site_id;
		} else {
			$result['errors'][] = 'site_id';
		}
	}

	// ids the target does not use are not stored
	if ($result['errors'] === [] && $result['denied'] === '') {
		$result['fields'] += array_fill_keys(array_diff(['host_id', 'graph_id', 'site_id'], plugin_tags_target_columns($target)), 0);
	}

	return $result;
}

/**
 * Quotes tag legend text as a single argument for RRDtool's own command
 * parser (`rrdtool -`), which Cacti uses to render graphs. Line breaks and
 * NUL bytes are removed, colons and double quotes are escaped as Cacti
 * core does for its legend text, and the text is wrapped in apostrophes.
 * RRDtool's parser has no backslash escape, so an apostrophe is written
 * as '"'"' (close, double-quoted apostrophe, reopen). Cacti's
 * cacti_escapeshellarg() is not used because on 1.2.29 and 1.3 it relies
 * on PHP's escapeshellarg(), whose '\'' form ends the argument early in
 * RRDtool. A tag description therefore can neither end the argument nor
 * start another argument or RRDtool command. Called from
 * plugin_tags_rrd_graph_graph_options().
 *
 * @param string $label The legend text, usually built from a tag description.
 *
 * @return string The quoted legend argument, ending in a left-justify (\l).
 */
function plugin_tags_rrd_legend(string $label): string {
	$label = str_replace(["\r", "\n", "\0"], [' ', ' ', ''], $label);
	$label = str_replace(['"', ':'], ['\"', '\:'], $label) . '\\l';

	return "'" . str_replace("'", "'\"'\"'", $label) . "'";
}

/**
 * Writes $message to the Cacti log, prefixed 'DEBUG:', when selective
 * debugging is enabled for this plugin. Called throughout poller_tags.php
 * wherever verbose diagnostic output is useful.
 *
 * @param string $message The message to log when debugging is enabled.
 *
 * @return void
 *
 * @global bool $debug Whether debugging is enabled, set by
 *                      tags_check_debug().
 */
function tags_debug($message = ''): void {
	global $debug;

	if ($debug) {
		cacti_log('DEBUG: ' . trim($message), true, 'TAGS');
	}
}

/**
 * Reads a persisted state value from the plugin_tags_state table, used to
 * detect changes between poller runs (e.g. reindex hashes, poller/plugin
 * status flags). Called throughout this file's change-detection functions
 * before comparing against a newly computed state.
 *
 * @param string $key The state_key to look up.
 *
 * @return string|null The stored state_value, or null when the state
 *                     table doesn't exist or the key has no value.
 */
function tags_state_get($key): ?string {
	if (!db_table_exists('plugin_tags_state')) {
		return null;
	}

	$value = db_fetch_cell_prepared('SELECT state_value FROM plugin_tags_state WHERE state_key = ?', [$key]);

	return $value === false ? null : $value;
}

/**
 * Persists a state value to the plugin_tags_state table (inserting or
 * updating as needed), used to detect changes between poller runs. Called
 * throughout this file's change-detection functions after evaluating the
 * current state.
 *
 * @param string $key   The state_key to store.
 * @param string $value The state_value to store.
 *
 * @return void
 */
function tags_state_set($key, $value): void {
	if (!db_table_exists('plugin_tags_state')) {
		return;
	}

	db_execute_prepared('INSERT INTO plugin_tags_state (state_key, state_value, updated)
		VALUES (?, ?, UNIX_TIMESTAMP()) ON DUPLICATE KEY UPDATE 
		state_value = VALUES(state_value), updated = VALUES(updated)',
		[$key, $value]);
}

/**
 * Hook implementation for Cacti's 'run_data_query' filter. Compares the
 * current set of SNMP indexes for a data query against the previously
 * recorded state and, when they differ, creates an
 * "auto_data_source_reindexed" tag noting the index count change. Called
 * by Cacti core via api_plugin_hook('run_data_query', ...) after a data
 * query re-index completes.
 *
 * @param array $data Hook payload; must include 'host_id' and
 *                    'snmp_query_id' for this function to act.
 *
 * @return array The unmodified $data array (this hook does not modify its
 *               payload).
 */
function plugin_tags_data_query_reindexed($data) {
	if (read_config_option('tags_data_source_reindexed') != 'on' ||
		empty($data['host_id']) || empty($data['snmp_query_id'])) {
		return $data;
	}

	$indexes = db_fetch_assoc_prepared('SELECT DISTINCT snmp_index FROM host_snmp_cache WHERE host_id = ? AND snmp_query_id = ? ORDER BY snmp_index', [$data['host_id'], $data['snmp_query_id']]);
	$indexes = array_column($indexes, 'snmp_index');
	$state   = ['hash' => sha1(implode("\n", $indexes)), 'count' => cacti_sizeof($indexes)];
	$key     = 'reindex:' . $data['host_id'] . ':' . $data['snmp_query_id'];
	$old_raw = tags_state_get($key);

	if ($old_raw !== null) {
		$old = json_decode($old_raw, true);

		if (is_array($old) && isset($old['hash']) && $old['hash'] !== $state['hash']) {
			$query_name  = db_fetch_cell_prepared('SELECT name FROM snmp_query WHERE id = ?', [$data['snmp_query_id']]);
			$description = sprintf('Reindex %s: %d -> %d indexes', $query_name, (int) ($old['count'] ?? 0), $state['count']);

			plugin_tags_create_tag(substr($description, 0, 64), 'device', (int) $data['host_id'], 0, read_config_option('tags_data_source_reindexed_color'), 'auto_data_source_reindexed');
		}
	}

	tags_state_set($key, (string) json_encode($state));

	return $data;
}

/**
 * Detects poller-interval overruns and data-collector up/down state
 * transitions for every enabled poller, creating tags for newly-detected
 * transitions. Runs only on the primary poller (poller_id 1) and only when
 * a primary device is configured. Called from poller_tags.php's main flow
 * when the 'tags_poller_overrun' or 'tags_data_collector_status' settings
 * are enabled.
 *
 * @return int The number of tags created during this run.
 *
 * @global array $config Cacti global configuration array; used to check
 *                        the current poller_id.
 */
function plugin_tags_check_poller_events(): int {
	global $config;

	$tags = 0;

	if ((int) $config['poller_id'] !== 1) {
		return $tags;
	}

	$primary_device = (int) read_config_option('tags_primary_device');

	if ($primary_device <= 0) {
		return $tags;
	}

	$poller_interval = read_config_option('poller_interval');

	$pollers = db_fetch_assoc('SELECT id, name, status, total_time, UNIX_TIMESTAMP() - UNIX_TIMESTAMP(last_status) AS heartbeat FROM poller WHERE disabled = "" ORDER BY id');

	foreach ($pollers as $poller) {
		$poller_id = (int) $poller['id'];

		if (read_config_option('tags_poller_overrun') == 'on') {
			$key      = 'poller_overrun:' . $poller_id;
			$overrun  = (float) $poller['total_time'] >= ($poller_interval - 1);
			$was_over = tags_state_get($key) === '1';

			if ($overrun && !$was_over) {
				$description = sprintf('Poller %s overrun: %.1fs / %ds', $poller['name'], $poller['total_time'], $poller_interval);
				plugin_tags_create_tag(substr($description, 0, 64), 'primary', $primary_device, 0, read_config_option('tags_poller_overrun_color'), 'auto_poller_overrun');
				$tags++;
			}

			tags_state_set($key, $overrun ? '1' : '0');
		}

		if ($poller_id > 1 && read_config_option('tags_data_collector_status') == 'on') {
			$key      = 'collector_down:' . $poller_id;
			$old_raw  = tags_state_get($key);
			$old      = $old_raw === null ? null : json_decode($old_raw, true);
			$down     = (int) $poller['heartbeat'] > $poller_interval * 2 || in_array((int) $poller['status'], [3, 5, 6], true);
			$was_down = is_array($old) && !empty($old['down']);
			$since    = $was_down ? (int) $old['since'] : time();

			if ($down && !$was_down) {
				$description = sprintf('Poller down: %s', $poller['name']);
				plugin_tags_create_tag(substr($description, 0, 64), 'primary', $primary_device, 0, read_config_option('tags_data_collector_status_color'), 'auto_data_collector_down');
				$tags++;
			} elseif (!$down && $was_down) {
				$description = sprintf('Poller recovered: %s, outage %s', $poller['name'], get_daysfromtime(time() - $since));
				plugin_tags_create_tag(substr($description, 0, 64), 'primary', $primary_device, 0, read_config_option('tags_data_collector_status_color'), 'auto_data_collector_recovered');
				$tags++;
			}

			tags_state_set($key, (string) json_encode(['down' => $down, 'since' => $down ? $since : 0]));
		}
	}

	return $tags;
}

/**
 * Monitors all installed plugins and generates tag events when a plugin is
 * enabled, disabled, or has its version changed.
 *
 * Monitors all installed plugins and generates tag events when:
 *   - a plugin is enabled (status changes to 1),
 *   - a plugin is disabled (status changes from 1),
 *   - a plugin version changes.
 *
 * Previous plugin states are stored in the plugin_tags_state table. Runs
 * only on the primary poller (poller_id 1) and only when a primary device
 * is configured. Called from poller_tags.php's main flow when the
 * 'tags_plugin_state' setting is enabled.
 *
 * @return int Number of generated tags.
 *
 * @global array $config Cacti global configuration array; used to check
 *                        the current poller_id.
 */

function plugin_tags_check_plugin_events(): int {
	global $config;

	$tags = 0;

	if ((int)$config['poller_id'] !== 1) {
		return $tags;
	}

	$primary_device = (int)read_config_option('tags_primary_device');

	if ($primary_device <= 0) {
		return $tags;
	}

	$plugins = db_fetch_assoc('SELECT directory, status, version
		FROM plugin_config
		ORDER BY directory');

	foreach ($plugins as $plugin) {
		$key = 'plugin:' . $plugin['directory'];

		$old_raw = tags_state_get($key);
		$old     = $old_raw === null ? null : json_decode($old_raw, true);

		$old_status  = is_array($old) ? (int)$old['status'] : null;
		$old_version = is_array($old) ? $old['version'] : null;

		$new_status  = (int)$plugin['status'];
		$new_version = $plugin['version'];

		// Plugin enabled
		if ($old_status !== null && $old_status != 1 && $new_status == 1) {
			$description = sprintf('Plugin enabled: %s %s', $plugin['directory'], $new_version);

			plugin_tags_create_tag(substr($description, 0, 64), 'primary', $primary_device, 0, read_config_option('tags_plugin_state_color'), 'auto_plugin_enabled');

			$tags++;

			// Plugin disabled
		} elseif ($old_status !== null && $old_status == 1 && $new_status != 1) {
			$description = sprintf('Plugin disabled: %s',$plugin['directory']);

			plugin_tags_create_tag(substr($description, 0, 64), 'primary', $primary_device, 0, read_config_option('tags_plugin_state_color'), 'auto_plugin_disabled');

			$tags++;

			// Plugin version changed
		} elseif ($old_version !== null && version_compare($old_version, $new_version, '!=')) {
			$description = sprintf('Plugin updated: %s %s → %s', $plugin['directory'], $old_version, $new_version);

			plugin_tags_create_tag(substr($description, 0, 64), 'primary', $primary_device, 0, read_config_option('tags_plugin_state_color'), 'auto_plugin_updated');

			$tags++;
		}

		tags_state_set($key, (string) json_encode([
			'status'  => $new_status,
			'version' => $new_version
		]));
	}

	return $tags;
}

/**
 * Hook implementation for Cacti's 'api_device_save' filter. Creates an
 * "auto_device_changed" tag for the saved device when the
 * 'tags_device_save' setting is enabled. Called by Cacti core via
 * api_plugin_hook('api_device_save', ...) after a device is saved.
 *
 * @param array $device The device values being saved; must include 'id'.
 *
 * @return array The unmodified $device array (this hook does not modify
 *               its payload).
 */

function plugin_tags_device_save($device) {
	if (read_config_option('tags_device_save') && $device['id'] > 0) {
		plugin_tags_create_tag(__('Device save/changed, id %s', $device['id'], 'tags'), 'device', $device['id'], 0, read_config_option('tags_device_save_color'), 'auto_device_changed');
	}

	return $device;
}

/**
 * Compares the running Cacti version against the previously recorded
 * version and creates an "auto_cacti_version_changed" tag when they
 * differ, then records the current version for next time. Called from
 * poller_tags.php's main flow when the 'tags_cacti_version' setting is
 * enabled.
 *
 * @return bool True if a tag was created; false otherwise.
 */
function plugin_tags_check_version(): bool {
	$current_version  = get_cacti_version();
	$previous_version = read_config_option('plugin_tags_cacti_version');

	if (isset($previous_version) && $current_version != $previous_version) {
		plugin_tags_create_tag('Cacti version changed: ' . $current_version, 'all', 0, 0, read_config_option('tags_cacti_version_color'), 'auto_cacti_version_changed');
		set_config_option('plugin_tags_cacti_version', $current_version);

		return true;
	} else {
		set_config_option('plugin_tags_cacti_version', $current_version);
	}

	return false;
}

/**
 * Checks every enabled host for newly-added devices and SNMP uptime
 * restarts, creating "auto_device_added"/"auto_device_restart" tags as
 * appropriate, then records each host's current uptime for the next
 * comparison. Called from poller_tags.php's main flow on every run.
 *
 * @return int The number of tags created during this run.
 *
 * @global array $config Cacti global configuration array (unused directly
 *                        here; declared for parity with other check_*
 *                        functions in this file).
 */
function plugin_tags_check_hosts(): int {
	global $config;

	$tags_host_restart   = read_config_option('tags_host_restart');
	$tags_host_added     = read_config_option('tags_host_added');
	$tags_primary_device = read_config_option('tags_primary_device');

	$tags = 0;

	if ($tags_host_restart) {
		$color_host_restart = read_config_option('tags_host_restart_color');
	}

	if ($tags_host_added) {
		$color_host_added = read_config_option('tags_host_added_color');
	}

	$hosts = db_fetch_assoc("SELECT id, snmp_sysUpTimeInstance, total_polls, ptu.uptime AS `old_uptime`
		FROM host AS h
		LEFT JOIN plugin_tags_uptime AS ptu
		ON h.id = ptu.host_id
		WHERE disabled != 'on' AND availability_method IN (1,2,5,6)");

	if (cacti_sizeof($hosts) > 0) {
		foreach ($hosts as $host) {
			if ($tags_host_added && $host['old_uptime'] === null && $host['total_polls'] < 10) { // adding new device
				if ($tags_primary_device > 0) {
					plugin_tags_create_tag(__('Device added, id %s', $host['id'], 'tags'), 'primary', $tags_primary_device, 0, $color_host_added, 'auto_device_added');
					$tags++;
				} else {
					cacti_log('Cannot create tag, primary device not set', false, 'tags');
				}

				plugin_tags_create_tag(__('Device added', 'tags'), 'device', $host['id'], 0, $color_host_added, 'auto_device_added');
				$tags++;

				continue;
			}

			if ($tags_host_restart && $host['old_uptime'] > $host['snmp_sysUpTimeInstance']
				&& $host['snmp_sysUpTimeInstance'] > 0) { // restart
				plugin_tags_create_tag(__('Restart, uptime was %s', get_daysfromtime($host['old_uptime'] / 100), 'tags'), 'device', $host['id'], 0, $color_host_restart, 'auto_device_restart');
				$tags++;
			}
		}
		db_execute("INSERT INTO plugin_tags_uptime (host_id, uptime)
			SELECT h.id, h.snmp_sysUpTimeInstance
			FROM host AS h
			WHERE h.disabled != 'on'
			AND h.availability_method IN (1,2,5,6)
			ON DUPLICATE KEY UPDATE
			uptime = VALUES(uptime)");
	}

	return $tags;
}

/**
 * Hook implementation for Cacti's 'device_remove' filter. Deletes all tag
 * events, archived tag events, and uptime records associated with the
 * removed devices. Called by Cacti core via
 * api_plugin_hook_function('device_remove', ...) when devices are deleted;
 * Cacti passes an array of device ids, from api_device_remove() and
 * api_device_remove_multi() alike.
 *
 * @param array|int $ids The ids of the devices being removed; a single id
 *                       is accepted too.
 *
 * @return array|int The $ids argument, unchanged, for the next plugin.
 */
function plugin_tags_device_remove($ids) {
	$hosts = [];

	foreach ((array) $ids as $id) {
		// only integers and numeric text: FILTER_VALIDATE_INT would turn true into 1, another device
		if (!is_int($id) && !is_string($id)) {
			continue;
		}

		// reject fractional and exponent forms rather than truncate them onto another device
		$host_id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

		if ($host_id !== false) {
			$hosts[$host_id] = $host_id;
		}
	}

	if (!cacti_sizeof($hosts)) {
		return $ids;
	}

	$hosts        = array_values($hosts);
	$placeholders = implode(', ', array_fill(0, count($hosts), '?'));

	foreach (['plugin_tags_event', 'plugin_tags_event_archive', 'plugin_tags_uptime'] as $table) {
		db_execute_prepared("DELETE FROM $table WHERE host_id IN ($placeholders)", $hosts);
	}

	return $ids;
}

/**
 * Hook implementation for Cacti's 'rrd_graph_graph_options' filter. Adds
 * VRULE markers and a legend listing tags relevant to the graph being
 * rendered (matching by primary/device/site/graph/all target and the
 * graph's time range), grouping automatic tags together once the legend
 * limit is exceeded. Called by Cacti core via
 * api_plugin_hook('rrd_graph_graph_options', ...) while building a graph's
 * RRDtool options. If a tag was created a few seconds ago, it may not be
 * displayed immediately, but only after the next polling cycle; this is
 * due to the graph's time limit.
 *
 * @param array $data The graph's RRDtool option data, including 'start',
 *                    'end', and 'graph_id'.
 *
 * @return array The $data array with a 'Tags' header appended to
 *               'graph_opts' and the tag VRULEs/legend entries added to
 *               'txt_graph_items' when matching tags exist.
 *
 * @global array $config      Cacti global configuration array; used to
 *                             load this plugin's color array.
 * @global array $tags_colors The plugin's tag color palette, loaded from
 *                             include/arrays.php.
 */
function plugin_tags_rrd_graph_graph_options($data) {
	global $config, $tags_colors;

	if (read_config_option('tags_hide_tags') == 'on') {
		return $data;
	}

	// Respect the graph drilldown 'Enable/Disable Tags' toggle (session state
	// set by plugin_tags_graph_button()); skip drawing when tags are disabled.
	if (isset($_SESSION['sess_config_array']['tags_draw']) && $_SESSION['sess_config_array']['tags_draw'] == 'off') {
		return $data;
	}

	require($config['base_path'] . '/plugins/tags/include/arrays.php');

	$tags = [];

	$all_colors = $tags_colors;

	$limit = read_config_option('tags_graph_limit');

	$host_id = db_fetch_cell_prepared('SELECT host_id FROM graph_local WHERE id = ?',
		[$data['graph_id']]);

	$tags_primary = db_fetch_assoc_prepared("SELECT id, tag_time, description, color, type FROM plugin_tags_event WHERE
		tag_time BETWEEN ? AND ? AND
		enabled='on' AND
		target = 'primary' AND
		host_id = ? AND
		graph_id = 0
		ORDER BY tag_time desc",
		[$data['start'], $data['end'], $host_id]);

	$tags_host = db_fetch_assoc_prepared("SELECT id, tag_time, description, color, type FROM plugin_tags_event WHERE
		tag_time BETWEEN ? AND ? AND
		enabled='on' AND
		target = 'device' AND
		host_id = ? AND
		graph_id = 0
		ORDER BY tag_time desc",
		[$data['start'], $data['end'], $host_id]);

	$tags_all = db_fetch_assoc_prepared("SELECT id, tag_time, description, color, type FROM plugin_tags_event WHERE
		tag_time BETWEEN ? AND ? AND
		enabled='on' AND
		target = 'all'
		ORDER BY tag_time desc",
		[$data['start'], $data['end']]);

	$tags_graph = db_fetch_assoc_prepared("SELECT id, tag_time, description, color, type FROM plugin_tags_event WHERE
		tag_time BETWEEN ? AND ? AND
		enabled='on' AND
		target = 'graph' AND
		host_id = ? AND
		graph_id = ?
		ORDER BY tag_time desc",
		[$data['start'], $data['end'], $host_id, $data['graph_id']]);

	$site_id = db_fetch_cell_prepared('SELECT site_id FROM host WHERE id = ?',
		[$host_id]);

	if ($site_id > 0) {
		$tags_site = db_fetch_assoc_prepared("SELECT id, tag_time, description, color, type FROM plugin_tags_event WHERE
			tag_time BETWEEN ? AND ? AND
			enabled='on' AND
			target = 'site' AND
			site_id = ?
			ORDER BY tag_time desc",
			[$data['start'], $data['end'], $site_id]);
	}

	if (isset($tags_primary) && is_array($tags_primary) && cacti_sizeof($tags_primary) > 0) {
		$tags = array_merge($tags, $tags_primary);
	}

	if (isset($tags_host) && is_array($tags_host) && cacti_sizeof($tags_host) > 0) {
		$tags = array_merge($tags, $tags_host);
	}

	if (isset($tags_all) && is_array($tags_all) && cacti_sizeof($tags_all) > 0) {
		$tags = array_merge($tags, $tags_all);
	}

	if (isset($tags_graph) && is_array($tags_graph) && cacti_sizeof($tags_graph) > 0) {
		$tags = array_merge($tags, $tags_graph);
	}

	if (isset($tags_site) && is_array($tags_site) && cacti_sizeof($tags_site) > 0) {
		$tags = array_merge($tags, $tags_site);
	}

	usort($tags, function ($a, $b) {
		return $b['tag_time'] <=> $a['tag_time'];
	});

	$count        = cacti_sizeof($tags);
	$legend_limit = max(1, (int) $limit);
	$vrule_limit  = $legend_limit * 5;
	$add          = [];

	if ($count > 0) {
		$data['graph_opts'] .= 'COMMENT:"Tags\\:\l"' . RRD_NL;

		if ($count <= $legend_limit) {
			foreach ($tags as $tag) {
				$color = array_key_exists($tag['color'], $all_colors) ? $tag['color'] : '999999';
				$label = date('y-m-d H:i', $tag['tag_time']) . ' ' . $tag['description'];

				$add[] = RRD_NL . 'VRULE:' . $tag['tag_time'] . "#$color:" . plugin_tags_rrd_legend($label) . RRD_NL;
			}
		} else {
			$automatic_groups = [];
			$manual_tags      = [];

			foreach ($tags as $tag) {
				if (tags_is_automatic_type($tag['type'])) {
					$type = $tag['type'];

					if (!isset($automatic_groups[$type])) {
						$automatic_groups[$type] = [
							'count'  => 0,
							'latest' => $tag,
							'dates'  => [],
						];
					}

					$automatic_groups[$type]['count']++;

					if (cacti_sizeof($automatic_groups[$type]['dates']) < 2) {
						$automatic_groups[$type]['dates'][] = $tag['tag_time'];
					}
				} else {
					$manual_tags[] = $tag;
				}
			}

			$automatic_groups = array_values($automatic_groups);
			usort($automatic_groups, function ($a, $b) {
				return $b['latest']['tag_time'] <=> $a['latest']['tag_time'];
			});

			$legend_entries = [];

			foreach (array_slice($automatic_groups, 0, $legend_limit) as $group) {
				$type       = $group['latest']['type'];
				$type_label = $tags_event_types[$type] ?? $type;
				$dates      = array_map(function ($timestamp) {
					return date('y-m-d H:i', $timestamp);
				}, $group['dates']);
				$label = $type_label . ' (' . $group['count'] . '): ' . implode(', ', $dates);

				$legend_entries[] = [
					'tag'   => $group['latest'],
					'label' => $label,
				];
			}

			$remaining = $legend_limit - cacti_sizeof($legend_entries);

			if ($remaining > 0) {
				foreach (array_slice($manual_tags, 0, $remaining) as $tag) {
					$legend_entries[] = [
						'tag'   => $tag,
						'label' => date('y-m-d H:i', $tag['tag_time']) . ' ' . $tag['description'],
					];
				}
			}

			$legend_by_id = [];

			foreach ($legend_entries as $entry) {
				$legend_by_id[$entry['tag']['id']] = plugin_tags_rrd_legend($entry['label']);
			}

			$rendered_legend_ids = [];

			foreach (array_slice($tags, 0, $vrule_limit) as $tag) {
				$color = array_key_exists($tag['color'], $all_colors) ? $tag['color'] : '999999';
				$line  = 'VRULE:' . $tag['tag_time'] . "#$color";

				if (isset($legend_by_id[$tag['id']])) {
					$line .= ':' . $legend_by_id[$tag['id']];
					$rendered_legend_ids[$tag['id']] = true;
				}

				$add[] = RRD_NL . $line . RRD_NL;
			}

			foreach ($legend_entries as $entry) {
				if (!isset($rendered_legend_ids[$entry['tag']['id']])) {
					$add[] = 'COMMENT:' . $legend_by_id[$entry['tag']['id']] . RRD_NL;
				}
			}
		}

		if (!empty($add)) {
			$add[] = 'COMMENT:"  \n"' . RRD_NL;

			if (is_array($data['txt_graph_items'])) {
				$data['txt_graph_items'] = array_merge($add, $data['txt_graph_items']);
			} elseif (is_string($data['txt_graph_items'])) {
				$data['txt_graph_items'] = implode(RRD_NL, $add) . $data['txt_graph_items'];
			} else {
				cacti_log('Error 01 - incorrect variable type', false, 'Tags');
			}
		}
	}

	return $data;
}

/**
 * Hook implementation for Cacti's 'graph_buttons'/'graph_buttons_thumbnails'
 * filters. Prints the drilldown action icon that toggles whether this
 * plugin's tag legend lines are drawn on graphs, showing 'Enable Tags' or
 * 'Disable Tags' per the current session state. Called by Cacti core via
 * api_plugin_hook('graph_buttons'/'graph_buttons_thumbnails', ...) while
 * rendering a graph's action buttons.
 *
 * @param array $data Hook payload; $data[1]['local_graph_id'] identifies
 *                    the current graph.
 *
 * @return void Outputs HTML directly.
 */
function plugin_tags_graph_button($data) {
	if (isset_request_var('tags_draw') || isset($_SESSION['sess_config_array']['tags_draw'])) {
		if (isset_request_var('tags_draw')) {
			if (get_nfilter_request_var('tags_draw') == 'on') {
				$draw = 'off';
			} else {
				$draw = 'on';
			}

			$_SESSION['sess_config_array']['tags_draw'] = $draw;
		} else {
			$draw = $_SESSION['sess_config_array']['tags_draw'];
		}
	} else {
		// Tags are drawn by default, preserving the plugin's prior behaviour.
		$draw                                       = 'on';
		$_SESSION['sess_config_array']['tags_draw'] = $draw;
	}

	// Drop any existing tags_draw parameter (? or & form) so a click never
	// leaves a duplicated, conflicting tags_draw in the URL.
	$url = $_SERVER['REQUEST_URI'];
	$url = preg_replace('/([?&])tags_draw=(?:on|off)/', '$1', $url);
	$url = str_replace('?&', '?', $url);
	$url = rtrim($url, '?&');

	if (!substr_count($url, '?')) {
		$separator = '?';
	} else {
		$separator = '&';
	}

	// Two complete strings so the label stays grammatical when translated.
	if ($draw == 'on') {
		$title = __esc('Disable Tags', 'tags');
	} else {
		$title = __esc('Enable Tags', 'tags');
	}

	print '<a class="iconLink tagsDraw" href="' . html_escape($url . $separator . 'tags_draw=' . $draw) . '" title="' . $title . '"><i class="tagsDraw fas fa-tags"></i></a><br/>';
}

/**
 * Inserts a new tag event row. For certain automatic tag types, the target
 * may be redirected to 'all' or the configured primary device (per the
 * 'tags_automatic_how' setting) before saving, to prevent duplicated
 * automatic tags across every device. Called throughout this file's
 * change-detection functions (plugin_tags_check_*, plugin_tags_device_*)
 * whenever a tag-worthy event is detected.
 *
 * @param string $description The tag's description text.
 * @param string $target      The tag's target scope ('all', 'primary',
 *                            'device', 'graph', or 'site').
 * @param int    $host_id     The associated host id, or 0 when not
 *                            applicable.
 * @param int    $graph_id    The associated graph id, or 0 when not
 *                            applicable.
 * @param string $color       The tag's six-character RGB color.
 * @param string $type        The tag's event type (e.g. 'manual' or an
 *                            'auto_*' type).
 *
 * @return bool True once the tag has been inserted, or false when an
 *              automatic tag needed a primary device that isn't
 *              configured.
 */
function plugin_tags_create_tag($description, $target, $host_id, $graph_id, $color, $type): bool {
	// In the settings, you can specify for certain automatic tags whether they should apply only to the primary device or to all devices.
	// I’m adjusting this here to prevent code duplication when there are multiple calls.

	if (in_array($type, ['auto_plugin_disabled', 'auto_plugin_enabled', 'auto_plugin_updated', 'auto_data_collector_down', 'auto_data_collector_recovered', 'auto_poller_overrun', 'auto_cacti_version_changed'], true)) {
		if (read_config_option('tags_automatic_how') == 'all') {
			db_execute_prepared("INSERT INTO plugin_tags_event
				(type, description, tag_time, target, host_id, graph_id, color, enabled)
				VALUES
				(?, ?, unix_timestamp(), 'all', 0, 0, ?, 'on')",
				[$type, $description, $color]);
		} else { // primary
			$primary_device = (int) read_config_option('tags_primary_device');

			if ($primary_device > 0) {
				db_execute_prepared("INSERT INTO plugin_tags_event
					(type, description, tag_time, target, host_id, graph_id, color, enabled)
					VALUES
					(?, ?, unix_timestamp(), 'primary', ?, 0, ?, 'on')",
					[$type, $description, $primary_device, $color]);
			} else {
				cacti_log('Cannot create tag, primary device not set', false, 'tags');

				return false;
			}
		}
	} else {
		db_execute_prepared("INSERT INTO plugin_tags_event
			(type, description, tag_time, target, host_id, graph_id, color, enabled)
			VALUES
			(?, ?, unix_timestamp(), ?, ?, ?, ?, 'on')",
			[$type, $description, $target, $host_id, $graph_id, $color]);
	}

	return true;
}

/**
 * Propagates changes to automatic-tag color and primary-device settings
 * onto already-created tag events, so existing tags stay consistent with
 * the user's latest configuration (e.g. re-coloring existing tags of a
 * type when its configured color changes). Runs automatically on every
 * poller run; called from poller_tags.php's main flow.
 *
 * @return bool True after settings changes have been processed.
 *
 * @global array $settings Cacti's registered Settings page fields (unused
 *                          directly here; declared for parity with other
 *                          settings-related functions).
 */
function plugin_tags_settings_update(): bool {
	global $settings;

	$tags_sett = [
		'tags_cacti_version_color',
		'tags_device_save_color',
		'tags_host_added_color',
		'tags_host_restart_color',
		'tags_data_source_reindexed_color',
		'tags_poller_overrun_color',
		'tags_data_collector_status_color',
		'tags_plugin_state_color',
		'tags_primary_device'
	];

	$automatic_types = [
		'tags_cacti_version_color'         => ['auto_cacti_version_changed'],
		'tags_device_save_color'           => ['auto_device_changed'],
		'tags_host_added_color'            => ['auto_device_added'],
		'tags_host_restart_color'          => ['auto_device_restart'],
		'tags_data_source_reindexed_color' => ['auto_data_source_reindexed'],
		'tags_poller_overrun_color'        => ['auto_poller_overrun'],
		'tags_data_collector_status_color' => ['auto_data_collector_down', 'auto_data_collector_recovered'],
		'tags_plugin_state_color'          => ['auto_plugin_enabled', 'auto_plugin_disabled', 'auto_plugin_updated'],
	];

	foreach ($tags_sett as $ts) {
		if (config_value_exists($ts . '_old')) {
			$old = read_config_option($ts . '_old');
			$act = read_config_option($ts);

			if ($act != $old) {
				switch ($ts) {
					case 'tags_primary_device':
						db_execute_prepared("UPDATE plugin_tags_event
							SET host_id = ?
							WHERE target = 'primary' AND
							host_id = ?",
							[$act, $old]);

						set_config_option($ts . '_old', $act);

						break;
					default:
						if (isset($automatic_types[$ts])) {
							foreach ($automatic_types[$ts] as $automatic_type) {
								db_execute_prepared('UPDATE plugin_tags_event
									SET color = ?
									WHERE type = ? AND
									color = ?',
									[$act, $automatic_type, $old]);
							}
						}

						set_config_option($ts . '_old', $act);

						break;
				}
			}
		} else { // save default as old values
			set_config_option($ts . '_old', read_config_option($ts));
		}
	}

	return true;
}

/**
 * Finds tag events older than the configured retention period
 * ('tags_retention' days) and moves them to the archive table. Called
 * from poller_tags.php's main flow on every run; a retention of 0 disables
 * archiving entirely.
 *
 * @return bool|void True when archiving is disabled (retention is 0);
 *                   otherwise no explicit return value.
 */
function plugin_tags_archive() {
	$retention_days = (int) read_config_option('tags_retention');

	if ($retention_days == 0) {
		return true;
	}

	$limit = time() - ($retention_days * 86400);

	$result = db_fetch_assoc_prepared('SELECT id
		FROM plugin_tags_event
		WHERE tag_time < ?',
		[$limit]);

	if (cacti_sizeof($result) > 0) {
		$ids = array_column($result, 'id');
		plugin_tags_move_old_events($ids);
	}
}

/**
 * Moves the given tag events from plugin_tags_event into
 * plugin_tags_event_archive, in batches of 50, then deletes them from the
 * active table. Called from plugin_tags_archive() for expired events and
 * from tags.php's form_actions() for manually-archived events.
 *
 * @param array $ids The plugin_tags_event.id values to archive.
 *
 * @return void
 */
function plugin_tags_move_old_events($ids): void {
	cacti_log('PLUGIN TAGS: moving ' . cacti_sizeof($ids) . ' records to the archive');

	foreach (array_chunk($ids, 50) as $chunk) {
		$chunk = array_map(intval(...), $chunk);

		$placeholders = implode(',', array_fill(0, count($chunk), '?'));

		db_execute_prepared("INSERT INTO plugin_tags_event_archive
			SELECT * FROM plugin_tags_event
			WHERE id IN ($placeholders)",
			$chunk);

		db_execute_prepared("DELETE FROM plugin_tags_event
			WHERE id IN ($placeholders)",
			$chunk);
	}
}
