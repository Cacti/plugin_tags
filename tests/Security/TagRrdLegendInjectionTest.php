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

it('requires POST and the manage realm for tag changes in tags.php', function () {
	$source = file_get_contents(__DIR__ . '/../../tags.php');

	expect($source)->toContain("api_plugin_user_realm_auth('tags_manage.php')")
		->and($source)->toContain("['save', 'actions'], true) && (\$_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'")
		->and($source)->toContain('is_device_allowed($host_id)')
		->and($source)->toContain('is_graph_allowed($graph_id)');
});
