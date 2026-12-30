<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDTool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Runs one tags.php request in its own PHP process, because the page ends
 * with exit. argv[1] is a throwaway directory that gets an include/auth.php
 * loading tags-page-auth.php, and argv[2] is the request as JSON.
 */

$dir = $argv[1];

@mkdir("$dir/include", 0700, true);
@mkdir("$dir/lib", 0700, true);
@mkdir("$dir/plugins/tags/include", 0700, true);

// the throwaway directory stands in for Cacti: the plugin's own files forward to the real ones
foreach (['functions.php', 'arrays.php'] as $file) {
	file_put_contents("$dir/plugins/tags/include/$file", '<?php require ' . var_export(dirname(__DIR__, 2) . "/include/$file", true) . ';');
}

file_put_contents("$dir/lib/timespan_settings.php", '<?php');
file_put_contents("$dir/include/auth.php", '<?php require ' . var_export(__DIR__ . '/tags-page-auth.php', true) . ';');
define('TAGS_PAGE_CASE', $argv[2]);
define('TAGS_PAGE_DIR', $dir);
chdir("$dir/plugins/tags");
require dirname(__DIR__, 2) . '/tags.php';
