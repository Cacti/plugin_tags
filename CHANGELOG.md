# ChangeLog

--- develop ---

* issue#59: The tag list, its row count, the edit form and the bulk actions now follow the user's device and graph permissions. Tags for all devices or a site stay visible. The device filter and the edit form name only what the user may view and what the tag's target uses, and only those ids are saved

--- 1.0.1 ---

* issue#53: Restore the missing data query hook on older installations so index changes create tags again, and keep the hook inactive while Tags is disabled
* issue#53: Index event time in both lists so fetching recent tags can stop at the page limit, and retry incomplete migrations on the next configuration check

--- 1.0 ---

* security: Quote tag legend text as one argument for RRDtool's own command parser, which Cacti uses to draw graphs, and remove line breaks from tag descriptions on save. The plugin quotes the text itself because Cacti 1.2.29 and 1.3 quote apostrophes in a form RRDtool does not read. A tag description can no longer add RRDtool graph arguments. On Cacti releases that pass line breaks through to RRDtool, it can no longer run another RRDtool command. A description containing an apostrophe no longer stops graphs from rendering
* security: Add the "Plugin Tags - Manage" realm, which is now required to add, edit, delete, enable, disable or archive tags; the "Plugin Tags - view" realm only lists them. On upgrade, every user and user group that held the view realm is granted the manage realm
* security: Accept a device or graph tag only for a device or graph the user is permitted to view, and limit the edit form's device and graph lists to those devices and graphs
* security: Require POST to save a tag or apply a bulk action, so Cacti's CSRF check covers every change
* security: Build the tag list query with bound parameters and only the list's own sort columns and directions, and validate the search filter with `sanitize_search_string`
* security: Escape the tag description wherever tags.php prints it (list, delete confirmation, edit header) and the host description column
* security: Add a version-safe CSP nonce (`plugin_tags_csp_nonce()`) to every inline `<script>` tag so pages stay compatible with Cacti's Content-Security-Policy nonce enforcement, while falling back cleanly on older Cacti releases that lack the `CactiSecureHeaders` class
* security: Replace the confirmation pages' inline `onClick='cactiReturnTo()'` Cancel buttons with the CSP-safe `cactiReturnTo` class so the pages no longer trip Cacti's Content-Security-Policy script-src-attr directive; see the README for the one-time `applySkin()` snippet needed when running Cacti below 1.2.31 (1.2.31+ binds the class automatically)
* security: Move the filter selects' inline onChange handlers into the ready block (and bind them via change, not click) so the page no longer trips Cacti's Content-Security-Policy script-src-attr directive
* issue#10: Require the plugin text domain on every translation helper in the contributor guidance, not only `__()` and `__esc()`
* issue: Fix the device_remove hook leaving tag events, archived events and uptime rows behind for deleted devices; Cacti passes the hook an array of device ids (since 1.2.0), which plugin_tags_device_remove() bound as a single value, so every delete failed with "Array to string conversion"
* issue: Fix searching the archive view, which queried the active table's description column
* issue: Fix sorting the tag list by the Automatic column, which sorted on a column that does not exist
* issue: Fix the site search on the tag edit form, which built an invalid query
* issue: Encode the search text in the filter and page links so searches containing `&`, `#` or `+` work
* issue: Select the Target and Type filters' "Any" option from their own values rather than the rows setting
* issue: Show the graph title instead of the graph template name when editing a graph tag
* issue: Remove a stray `>` from the disable, enable and archive confirmations, and stop the disable and enable confirmations from saying "delete" for several items
* issue: Use the plugin text domain for the strings that had none or used `mactrack`
* issue: Refresh the README's release and source compatibility, installation guidance and source-checked behavior
* issue: Batch permission changes in plugin CI and fail the log check when the Cacti log is missing or unreadable. Remove unsupported Composer quality steps from the Cacti 1.2.x fixture
* issue: Run the CI poller with the shared runner group so RRD files and structured directories pass permission verification
* issue: Measure CI coverage with xdebug instead of pcov so the plugin's own sources are instrumented (pcov auto-scopes to the Composer root and skipped cacti/plugins/, leaving the patch-coverage gate with nothing to measure)
* issue: Enforce patch coverage of changed lines in CI and remove the inert COMPOSER_ROOT_VERSION env from the Pest step
* issue: Pin the CI database image and shared test dependencies, disable persisted checkout credentials, and limit workflow permissions and runtime
* issue: Harmonize CI workflow, issue/PR templates, and PHP-compatibility test structure with the shared Cacti plugin baseline
* feature: Ship translation catalogs for all 42 Cacti locales
* feature: Add an option to hide tags from graphs
* feature: Turn the graph drilldown button into an 'Enable Tags'/'Disable Tags' toggle that reflects the current session state and shows or hides this plugin's tag legend lines on graphs, rather than a static link, so it reads cleanly as a label in Cacti's graph action menu
* feature: Initial public release

-----------------------------------------------
Copyright (c) 2004-2026 - The Cacti Group, Inc.
