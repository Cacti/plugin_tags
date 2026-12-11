# AI Coding Agent Instructions

## Priority Guidelines

When generating code for this repository:

1. **Version Compatibility**: This is a Cacti plugin (`tags`, version 0.1) targeting Cacti 1.2.29+
2. **Context Files**: Prioritize patterns and standards defined in this file (`AGENTS.md`)
3. **Codebase Patterns**: When context files don't provide specific guidance, scan the codebase for established patterns
4. **Architectural Consistency**: Maintain plugin-based architecture extending Cacti core
5. **Code Quality**: Prioritize security, maintainability, and compatibility in all generated code

## Technology Stack

### Core Technologies
- **PHP**: Compatible with Cacti 1.2.x supported versions
- **Platform**: Cacti Plugin Architecture — colour tags on devices/graphs/sites, manual or automatic (e.g. restarts, reindexing, plugin state changes, version changes)
- **Database**: MySQL/MariaDB

### Key Dependencies
- Cacti core framework (`api_plugin_*`, `db_*`)
- `include/` shared logic; `themes/` CSS overlays

## Project Structure

```
tags/               # Repository root (install to plugins/tags/ in Cacti)
├── images/         # UI icons (including tags_example.png used in README)
├── include/        # Shared functions/database helpers
├── themes/         # CSS theme overlays
├── tags.php        # Main tag administration/list UI
├── poller_tags.php # Background poller entry point (CLI)
├── INFO            # Plugin metadata (name, version, compat)
├── README.md
└── setup.php       # Plugin install/uninstall/upgrade hooks
```

## Naming Conventions

### Function Names
Unlike some other Cacti plugins, **this plugin uses the `plugin_tags_` prefix consistently for essentially all functions**, including hook callbacks that other plugins would give a shorter domain prefix (`plugin_tags_config_arrays()`, `plugin_tags_poller_bottom()`, `plugin_tags_page_head()`, `plugin_tags_device_remove()`). Match this repo's actual convention — do not split hook vs. internal functions into two different prefixes here, since that is not the pattern this codebase uses.

### Database Tables
All plugin tables are prefixed `plugin_tags_`:

```
plugin_tags_event, plugin_tags_event_archive, plugin_tags_uptime, plugin_tags_state
```

### Documentation Comments
Functions in this repository consistently use PHPDoc-style block comments (`/** ... * @return ... */`) above each function — follow this existing convention for new functions rather than omitting doc comments.

## Code Style

### Indentation and Formatting
- **Tabs**: Use tabs (not spaces) for indentation throughout all PHP files.
- **Braces**: Opening brace on the same line for functions and control structures.
- **Spacing**: Space after control structure keywords (`if`, `foreach`, `while`).

### File Headers
ALL PHP files MUST include the standard GPL v2 license header used throughout this repository (see `setup.php`), crediting "The Cacti Group".

### JavaScript

- **Scope:** These rules apply to new JavaScript and to the code you are editing. Existing Cacti JavaScript, such as core's shared card library and the plugin dashboard scripts, still uses native DOM APIs heavily. Do not rewrite existing code only to comply. Vendored and third-party libraries are exempt and must not be modified. This includes the libraries bundled with Cacti core (jQuery, jQuery UI, and the other third-party files under `include/js/`).
- In new or edited code, use jQuery for DOM selection and manipulation, and always reference it through the `$` alias, for example `$('#id')`, `$('.class').addClass('active')`, and `$(document).on('click', '.selector', handler)`.
- In new or edited code, do not use native DOM APIs to select or manipulate elements (`document.getElementById()`, `document.querySelector()`/`querySelectorAll()`, `getElementsByClassName()`, `innerHTML`, `classList`, `element.style`, `addEventListener()`, and similar), and do not write the long-form `jQuery(...)` in place of `$`.
- **Untrusted data:** Insert untrusted or user-supplied plain text with `.text()`, and set form control values with `.val()`. Pass untrusted values to `.attr()` only for fixed, inert attributes such as `title`, `alt`, or `aria-label`, with one exception: an untrusted URL may be assigned to `href` on an `<a>` element or `src` on an `<img>` element, but only after it is validated against an allowed scheme (for example `https:` or `http:`, never `javascript:` or `data:`) and, where appropriate, an allowed origin. Never put untrusted values in event-handler attributes (`onclick`, `onerror`, and the other `on*` attributes), `style`, or `srcdoc`, because the browser interprets those values as code. Keep the URLs of scripts, stylesheets, iframes, objects, and form `action` targets under application control. Never build them from untrusted input, because an allowed `https:` scheme does not make the fetched content safe. Use `.html()` only with markup that was already escaped server-side by Cacti's helpers (for example `html_escape()`). `$(el).html(userData)` is the same XSS sink as `innerHTML`.
- **jQuery version:** Use the jQuery bundled with Cacti core. Do not add, vendor, or load from a CDN another copy of jQuery or jQuery UI. Cacti `develop` ships jQuery 4.x and Cacti 1.2.x ships jQuery 3.x, so write code that runs on both. Avoid the APIs removed in jQuery 4, such as `$.trim()`, `$.isArray()`, `$.isFunction()`, `$.isNumeric()`, `$.type()`, `$.parseJSON()`, and `$.now()`. Use native equivalents instead, such as `String.prototype.trim()`, `Array.isArray()`, `typeof`, `JSON.parse()`, and `Date.now()`.

## Security Standards

### SQL Query Security
Use prepared statements for anything involving variable input:

```php
// CORRECT
db_fetch_cell_prepared('SELECT COUNT(*) FROM plugin_hooks WHERE name = ? AND hook = ?', ['tags', 'run_data_query']);

// WRONG - never do this with request-derived values
db_execute("DELETE FROM plugin_tags_event WHERE id = $id");
```

### Input Validation
Use `get_filter_request_var()` / `get_nfilter_request_var()` for request input; never read `$_GET`/`$_POST` directly.

`get_filter_request_var()` (and its `gfrv()` shorthand, where available) called with only the
`$name` argument (no regex/filter as the 2nd/3rd argument) already validates the value as numeric
and returns it as a **string** -- it does not return an int, and it halts execution if the request
value is not numeric. Because of this, do NOT cast its output to `(int)` when the result is only
used for string output (e.g. `print`/`echo`, string concatenation, embedding in HTML/JS); the cast
is redundant. Only cast when the value is genuinely used in an integer/numeric context (e.g.
arithmetic, strict `===` comparisons).

## Database Operations

### Data Ownership Hooks
This plugin implements the `plugin_tags_has_data()` / `plugin_tags_remove_data()` pair (used by Cacti's plugin management to offer "remove data on uninstall"). Keep both in sync: if new plugin-owned tables/settings are added, add their cleanup to `plugin_tags_remove_data()` as well.

### Upgrade Handling
`plugin_tags_check_config()` re-registers the `run_data_query` hook if missing (self-healing pattern) in addition to the normal `plugin_tags_upgrade()` version check — follow this same self-healing approach for any hook that might be silently missing after an upgrade.

## Internationalization

ALL user-facing strings MUST use a translation helper (`__()`, `__n()`, `__esc()`, etc.) with the `'tags'` text domain.

## Plugin Architecture

### Plugin Hooks
Register all plugin hooks in `plugin_tags_install()` (`setup.php`):

```php
api_plugin_register_hook('tags', 'draw_navigation_text',     'plugin_tags_draw_navigation_text',    'setup.php');
api_plugin_register_hook('tags', 'config_arrays',            'plugin_tags_config_arrays',           'setup.php');
api_plugin_register_hook('tags', 'config_settings',          'plugin_tags_config_settings',         'setup.php');
api_plugin_register_hook('tags', 'page_head',                'plugin_tags_page_head',               'setup.php');
api_plugin_register_hook('tags', 'poller_bottom',            'plugin_tags_poller_bottom',           'setup.php');
api_plugin_register_hook('tags', 'device_remove',            'plugin_tags_device_remove',           'include/functions.php');
api_plugin_register_hook('tags', 'rrd_graph_graph_options',  'plugin_tags_rrd_graph_graph_options', 'include/functions.php');
api_plugin_register_hook('tags', 'graph_buttons',            'plugin_tags_graph_button',            'include/functions.php');
api_plugin_register_hook('tags', 'graph_buttons_thumbnails', 'plugin_tags_graph_button',            'include/functions.php');
api_plugin_register_hook('tags', 'api_device_save',          'plugin_tags_device_save',             'include/functions.php');
api_plugin_register_hook('tags', 'run_data_query',           'plugin_tags_data_query_reindexed',    'include/functions.php');

api_plugin_register_realm('tags', 'tags.php', __('Plugin Tags - view', 'tags'), 1);
```

`plugin_tags_setup_manage_realm()` (`include/database.php`) registers the second realm, **Plugin Tags - Manage**, on the pseudo file `tags_manage.php`; `tags.php` checks it with `api_plugin_user_realm_auth('tags_manage.php')` before any add/edit/save/bulk action. Keep `setup` in that function's name: Cacti's `api_plugin_valid_entrypoint()` only accepts realm registration from functions named for install/upgrade/setup.

### Automatic Tag Events
Automatic tags (device restart, reindex, plugin enable/disable/update, Cacti version change) are recorded as timestamped events in `plugin_tags_event`/`plugin_tags_event_archive`; keep new automatic-tag triggers consistent with this event-log pattern rather than storing derived state ad hoc.

## Best Practices

1. Keep the `plugin_tags_` prefix for new functions in this repo, including hook callbacks — do not introduce a shorter internal prefix.
2. Add PHPDoc blocks to new functions, matching existing style.
3. Keep `plugin_tags_has_data()`/`plugin_tags_remove_data()` in sync with any new plugin-owned storage.
4. Wrap all user-facing strings with `__('text', 'tags')`.

## Common Pitfalls to Avoid

```php
// WRONG - forgetting to also clean up new data in plugin_tags_remove_data()
// (adding a new table but never removing it on uninstall)

// CORRECT - mirror new tables/settings in plugin_tags_remove_data()
function plugin_tags_remove_data() {
	db_execute('DROP TABLE IF EXISTS plugin_tags_event');
	db_execute('DROP TABLE IF EXISTS plugin_tags_event_archive');
	db_execute('DROP TABLE IF EXISTS plugin_tags_uptime');
	db_execute('DROP TABLE IF EXISTS plugin_tags_state');
	// add new tables here too
	return true;
}
```

## Version Control

Document all changes in `CHANGELOG.md`; use descriptive commit messages referencing issue/PR numbers when applicable.

## CI & Dependency Baselines

- Do not commit a `composer.json` or `composer.lock` in this plugin's own repo root — the shared CI workflow installs Pest/dev dependencies into Cacti's own Composer-managed vendor tree (checked out alongside the plugin). Use Cacti's `composer.json`, not a plugin-local one.
- For local PHPStan and PHP-CS-Fixer checks, use Cacti core's configuration and target this plugin's directory. Keep the configuration files in the core checkout.
- Prefer Cacti's `cacti_count()`/`cacti_sizeof()` wrappers over the raw `count()`/`sizeof()` builtins in new or edited code.

## Internationalization (i18n)

- Translatable strings are managed with GNU gettext via `locales/build_gettext.sh`. `locales/po/cacti.pot` is the source template; Weblate owns syncing the per-language `.po`/`.mo` files from it.
- **Never commit the per-language `.po` or compiled `.mo` files** (`locales/po/*.po`, `locales/LC_MESSAGES/*.mo`) in a plugin PR. Weblate is the sole owner of those catalogs, and regenerating them here produces spurious diffs and merge conflicts. `locales/po/cacti.pot` is the ONLY translation artifact a PR may add or modify.
- When a pull request adds or changes a string wrapped in `__()`/`__n()`/`__esc()`/`__x()`/`__xn()`/`__gettext()`, run `locales/build_gettext.sh` before pushing and stage `locales/po/cacti.pot` only. `build_gettext.sh` also rewrites the `.po`/`.mo` files as a side effect; revert those before committing (`git checkout -- locales/po/*.po locales/LC_MESSAGES`), or run only the `xgettext` step that targets `cacti.pot`.

## References

- [Cacti main repo](https://github.com/Cacti/cacti/tree/1.2.x)
- [Cacti Documentation](https://www.github.com/Cacti/documentation)
- `README.md` for feature descriptions
- `CHANGELOG.md` for version history

## Security & Quality Conventions

These conventions apply across the Cacti plugin fleet and should be followed whenever touching
existing code or adding new code, not just in dedicated cleanup passes:

- **No hardcoded third-party hosts.** Never hardcode a third-party IP address, hostname, or URL
  in plugin code (even for tooling/download helpers). Expose it as a plugin setting instead, with
  secure-by-default values (e.g. an SSL-verification setting that defaults to verify-on).
- **Prepared statements over `db_qstr()`.** Build dynamic `WHERE` clauses using the
  `$sql_where`/`$sql_params` prepared-statement pattern, not string concatenation via `db_qstr()`.
- **Use `html_escape_request_var()`.** Prefer it over the `html_escape(get_request_var(...))` call
  chain.
- **Harden `unserialize()`.** Always pass `['allow_classes' => false]` as the second argument.
- **i18n text domain.** Every translation helper call (`__()`, `__n()`, `__x()`, `__xn()`,
  `__gettext()`, and their `__esc*()` variants such as `__esc()` and `__esc_n()`) must include
  this plugin's text domain as the final argument, except when deliberately reusing a literal,
  untranslated Cacti-core label.
- **Plugin table-creation API.** Use `api_plugin_db_table_create()`/`api_plugin_db_add_column()`
  (from Cacti core's `lib/plugins.php`) instead of raw `CREATE TABLE`/`ALTER TABLE ... ADD COLUMN`.
  Both are idempotent (safe no-ops when already applied), so the same call can run unconditionally
  from both the install AND upgrade paths.
- **PHPDoc shape.** Every function gets a PHPDoc block: a one-line description, a blank comment
  line, `@param` lines, a blank comment line, then `@return`. Infer parameter/return types from
  actual usage; don't change the function's real type-hints in the same pass (let static analysis
  flag mismatches separately). Skip vendored third-party library files.

## File manifest & upgrade pruning

The plugin ships a root `manifest.json` with three arrays: `tombstones` (files/directories older versions shipped that have since moved or been removed), `expected` (the top-level files and directories that ship today, directories written with a trailing `/`), and `whitelist` (paths holding user data that must never be touched). Keep `expected` current: CI runs `tests/bin/validate-manifest.php`, which fails on any drift between `expected` and the real top-level tree (it ignores `tests/`, `phpunit.xml`, `.git*`, `.md*`, and whitelisted paths). Custom customer CSS/theme files belong in `expected`, and stylesheets live in `css/` (not `themes/`). On upgrade, `tags_prune_files()` deletes the tombstoned paths, the dev-only `tests/` tree, and the `phpunit.xml` test config, leaves `whitelist`, `.git*`, and `.md*` alone, and logs (without removing) any top-level entry the manifest does not account for. As a safety measure it refuses any tombstone that resolves outside the plugin directory (a tampered manifest.json) and logs a warning for any file or directory it cannot remove. When you move or delete a shipped file, add its old path to `tombstones` and update `expected` in the same change.
