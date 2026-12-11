<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDTool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Tag descriptions reach the RRDtool graph command as legend text. They
 * must stay one quoted argument: a quote must not end it and a line break
 * must not start a new RRDtool command on the `rrdtool -` pipe.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../include/functions.php';
});

it('keeps an apostrophe inside the single legend argument', function () {
	expect(plugin_tags_rrd_legend("Bob's reboot"))->toBe("'Bob'\"'\"'s reboot\\l'");
});

it('flattens line breaks so no second RRDtool command can start', function () {
	$legend = plugin_tags_rrd_legend("x\ngraph /var/www/html/x.php\r\nTEXT");

	expect($legend)->not->toContain("\n")
		->and($legend)->not->toContain("\r")
		->and($legend)->toBe("'x graph /var/www/html/x.php  TEXT\\l'");
});

it('escapes colons and double quotes like core legend text', function () {
	expect(plugin_tags_rrd_legend('a:b "c"'))->toBe("'a\\:b \\\"c\\\"\\l'");
});

it('no longer builds raw single-quoted legends in the graph hook', function () {
	$source = file_get_contents(__DIR__ . '/../../include/functions.php');

	expect($source)->not->toContain(":'\$label\\l'")
		->and($source)->not->toContain('COMMENT:"\' . $label');
});

/**
 * Runs the graph options hook over the given tags (returned as the
 * primary-device query result) with the given legend limit.
 *
 * @param array<int, array<string, mixed>> $tags  Tag rows.
 * @param int                              $limit The tags_graph_limit setting.
 *
 * @return string The tag items the hook added, joined.
 */
function tags_test_graph_items(array $tags, int $limit): string {
	if (!defined('RRD_NL')) {
		define('RRD_NL', " \\\n");
	}

	$GLOBALS['__test_config_options']                  = array('tags_graph_limit' => $limit);
	$GLOBALS['__test_db_fetch_assoc_prepared_queue']   = array($tags);
	$_SESSION                                          = array();

	$data = plugin_tags_rrd_graph_graph_options(array('graph_id' => 1, 'start' => 0, 'end' => 1000, 'graph_opts' => '', 'txt_graph_items' => array()));

	$GLOBALS['__test_db_fetch_assoc_prepared_queue'] = array();

	return implode('', $data['txt_graph_items']);
}

/**
 * Builds a tag row for tags_test_graph_items().
 */
function tags_test_tag(int $id, int $time, string $description, string $type = 'manual'): array {
	return array('id' => $id, 'tag_time' => $time, 'description' => $description, 'color' => 'ff0000', 'type' => $type);
}

it('quotes each legend when every tag fits in the legend', function () {
	$items = tags_test_graph_items(array(tags_test_tag(1, 100, "Bob's\nreboot")), 5);

	expect($items)->toContain("VRULE:100#ff0000:'")
		->and($items)->toContain("'\"'\"'s reboot\\l'")
		->and($items)->not->toContain("\nreboot");
});

it('quotes a grouped legend drawn on its own VRULE', function () {
	$items = tags_test_graph_items(array(
		tags_test_tag(1, 100, "it's", 'auto_device_restart'),
		tags_test_tag(2, 90, 'manual one'),
	), 1);

	expect($items)->toMatch("/VRULE:100#ff0000:'Device Restart \\(1\\)\\\\: [^\\n]*\\\\l'/");
});

it('quotes a manual tag legend that fills the grouped legend', function () {
	$items = tags_test_graph_items(array(
		tags_test_tag(1, 100, 'restart', 'auto_device_restart'),
		tags_test_tag(2, 90, "O'Brien's change"),
		tags_test_tag(3, 80, 'older change'),
	), 2);

	expect($items)->toContain("VRULE:90#ff0000:'")
		->and($items)->toContain("O'\"'\"'Brien'\"'\"'s change\\l'")
		->and($items)->not->toContain('older change');
});

it('quotes a grouped legend printed as a COMMENT when its VRULE is not drawn', function () {
	$tags = array();

	for ($i = 1; $i <= 6; $i++) {
		$tags[] = tags_test_tag($i, 200 - $i, "manual $i");
	}

	$tags[] = tags_test_tag(7, 50, "x'y", 'auto_device_restart');

	$items = tags_test_graph_items($tags, 1);

	expect($items)->toContain("COMMENT:'Device Restart (1)\\: ")
		->and($items)->not->toContain('VRULE:50#');
});

it('requires POST and the manage realm for tag changes in tags.php', function () {
	$source = file_get_contents(__DIR__ . '/../../tags.php');

	expect($source)->toContain("api_plugin_user_realm_auth('tags_manage.php')")
		->and($source)->toContain("['save', 'actions'], true) && (\$_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'")
		->and($source)->toContain('is_device_allowed($host_id)')
		->and($source)->toContain('is_graph_allowed($graph_id)');
});
