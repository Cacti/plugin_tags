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

/**
 * Compares the plugin's INFO-file version against the version recorded in
 * plugin_config, updates the stored value, and ensures the state table
 * exists. Invoked by Cacti's plugin architecture (via
 * plugin_tags_check_config()) to bring an existing installation up to
 * date.
 *
 * @return bool False if the migration needs to be retried.
 *
 * @global array $config Cacti global configuration array; used to load
 *                        this plugin's functions.php.
 */
function plugin_tags_upgrade(): bool {
	global $config;

	include_once($config['base_path'] . '/plugins/tags/include/functions.php');

	$info = plugin_tags_version();
	$new  = $info['version'];
	$old  = db_fetch_cell('SELECT version FROM plugin_config WHERE directory="tags"');

	plugin_tags_setup_state_table();
	plugin_tags_setup_manage_realm();

	// Cacti accepts registrations only from install, setup or upgrade functions.
	$hook_exists = db_fetch_cell_prepared('SELECT COUNT(*) FROM plugin_hooks WHERE name = ? AND hook = ?', ['tags', 'run_data_query']);

	if (!$hook_exists) {
		api_plugin_register_hook('tags', 'run_data_query', 'plugin_tags_data_query_reindexed', 'include/functions.php', api_plugin_is_enabled('tags'));
	}

	if ($new != $old) {
		foreach (['plugin_tags_event', 'plugin_tags_event_archive'] as $table) {
			if (!db_index_exists($table, 'tag_time') && !db_add_index($table, 'INDEX', 'tag_time', ['tag_time'])) {
				return false;
			}
		}

		if (!db_execute_prepared('UPDATE plugin_config SET version = ? WHERE directory = ?', [$new, 'tags'])) {
			return false;
		}

		tags_prune_files();
	}

	return true;
}

/**
 * Creates the plugin_tags_event, plugin_tags_event_archive, and
 * plugin_tags_uptime database tables used to store active/archived tag
 * events and device uptime, then ensures the state table exists. Called
 * once from plugin_tags_install() when the plugin is first installed.
 *
 * @return void
 */
function plugin_tags_setup_table(): void {
	$data              = [];
	$data['columns'][] = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'auto_increment' => true];
	$data['columns'][] = ['name' => 'type', 'type' => 'varchar(32)', 'NULL' => false, 'default' => 'manual'];
	$data['columns'][] = ['name' => 'description', 'type' => 'varchar(64)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'tag_time', 'type' => 'int(22)', 'NULL' => false];
	$data['columns'][] = ['name' => 'target', 'type' => "enum('all','site','device','graph','primary')", 'NULL' => false, 'default' => 'all'];
	$data['columns'][] = ['name' => 'host_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'graph_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'site_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'color', 'type' => 'varchar(6)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'enabled', 'type' => 'varchar(2)', 'NULL' => false, 'default' => 'on'];
	$data['primary']   = 'id';
	$data['keys'][]    = ['name' => 'tag_time', 'columns' => ['tag_time']];
	$data['type']      = 'InnoDB';
	$data['comment']   = 'Holds events';
	api_plugin_db_table_create('tags', 'plugin_tags_event', $data);

	$data              = [];
	$data['columns'][] = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'auto_increment' => true];
	$data['columns'][] = ['name' => 'type', 'type' => 'varchar(32)', 'NULL' => false, 'default' => 'manual'];
	$data['columns'][] = ['name' => 'description', 'type' => 'varchar(64)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'tag_time', 'type' => 'int(22)', 'NULL' => false];
	$data['columns'][] = ['name' => 'target', 'type' => "enum('all','site','device','graph','primary')", 'NULL' => false, 'default' => 'all'];
	$data['columns'][] = ['name' => 'host_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'graph_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'site_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'color', 'type' => 'varchar(6)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'enabled', 'type' => 'varchar(2)', 'NULL' => false, 'default' => 'on'];
	$data['primary']   = 'id';
	$data['keys'][]    = ['name' => 'tag_time', 'columns' => ['tag_time']];
	$data['type']      = 'InnoDB';
	$data['comment']   = 'Events archive';
	api_plugin_db_table_create('tags', 'plugin_tags_event_archive', $data);

	$data              = [];
	$data['columns'][] = ['name' => 'host_id', 'type' => 'int(11)', 'NULL' => false];
	$data['columns'][] = ['name' => 'uptime', 'type' => 'bigint(20)', 'NULL' => false, 'default' => '0'];
	$data['primary']   = 'host_id';
	$data['type']      = 'InnoDB';
	$data['comment']   = 'Holds device uptime';
	api_plugin_db_table_create('tags', 'plugin_tags_uptime', $data);

	plugin_tags_setup_state_table();
}

/**
 * Creates the plugin_tags_state database table, if it doesn't already
 * exist, used to persist state-transition detection data between poller
 * runs. Called from plugin_tags_setup_table() and plugin_tags_upgrade().
 *
 * @return void
 */
function plugin_tags_setup_state_table(): void {
	if (db_table_exists('plugin_tags_state')) {
		return;
	}

	$data              = [];
	$data['columns'][] = ['name' => 'state_key', 'type' => 'varchar(128)', 'NULL' => false];
	$data['columns'][] = ['name' => 'state_value', 'type' => 'text', 'NULL' => false];
	$data['columns'][] = ['name' => 'updated', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['primary']   = 'state_key';
	$data['type']      = 'InnoDB';
	$data['comment']   = 'Holds Tags plugin state transitions';

	api_plugin_db_table_create('tags', 'plugin_tags_state', $data);
}

/**
 * Registers the "Plugin Tags - Manage" realm, which is required to create,
 * edit, delete, enable/disable and archive tags (the tags.php realm only
 * lists them). The realm is keyed to the pseudo file tags_manage.php and
 * checked with api_plugin_user_realm_auth(). When the realm is first added
 * to an existing install, every user and user group that already holds
 * the tags.php realm is granted it too, so upgrading does not take away
 * access anyone had. Called from plugin_tags_install() and
 * plugin_tags_upgrade(); the function name must keep the word 'setup' so
 * Cacti's api_plugin_valid_entrypoint() accepts the realm registration.
 *
 * @return void
 */
function plugin_tags_setup_manage_realm(): void {
	$manage_id = (int) db_fetch_cell_prepared('SELECT id
		FROM plugin_realms
		WHERE plugin = ?
		AND file = ?',
		['tags', 'tags_manage.php']);

	if ($manage_id > 0) {
		return;
	}

	api_plugin_register_realm('tags', 'tags_manage.php', __('Plugin Tags - Manage', 'tags'), false);

	$manage_id = (int) db_fetch_cell_prepared('SELECT id
		FROM plugin_realms
		WHERE plugin = ?
		AND file = ?',
		['tags', 'tags_manage.php']);

	$view_id = (int) db_fetch_cell_prepared('SELECT id
		FROM plugin_realms
		WHERE plugin = ?
		AND file = ?',
		['tags', 'tags.php']);

	if ($manage_id > 0 && $view_id > 0) {
		db_execute_prepared('INSERT IGNORE INTO user_auth_realm
			(realm_id, user_id)
			SELECT ?, user_id
			FROM user_auth_realm
			WHERE realm_id = ?',
			[$manage_id + 100, $view_id + 100]);

		if (db_table_exists('user_auth_group_realm')) {
			db_execute_prepared('INSERT IGNORE INTO user_auth_group_realm
				(realm_id, group_id)
				SELECT ?, group_id
				FROM user_auth_group_realm
				WHERE realm_id = ?',
				[$manage_id + 100, $view_id + 100]);
		}
	}
}
