# Change Log for Legacy Redirector

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.0-rc.1] - 2026-12-03

2.0.0 is a rewrite of the plugin. The entries below describe the difference between 1.3.0, the last tagged release, and 2.0.0; work that only fixed code added during the 2.0 development cycle is folded into the entry for the feature it belongs to.

**Breaking Changes:**

- The plugin is renamed from "WPCOM Legacy Redirector" to "Legacy Redirector". The `WPCOM` prefix was a misnomer: the plugin is not specific to WordPress.com and runs on any WordPress install. Its translatable strings, new in 2.0, use the `legacy-redirector` text domain, and the `X-Redirect-By` header reads `Legacy Redirector`. Three things deliberately keep the old name because changing them would break working installs for no user benefit: the main plugin file stays `wpcom-legacy-redirector.php` so existing installs stay active through the upgrade, the Composer package stays `automattic/wpcom-legacy-redirector` so nobody has to edit their `require` line, and the `vip-legacy-redirect` post type stays as it is because it holds live data. The migration's new options (the `wpcom_legacy_redirector_db_version` family) use the old prefix too, because `develop` snapshots already hold live state in them.
- Requires PHP 8.3 or later (1.3.0 declared no minimum).
- Requires WordPress 6.8 or later (previously 4.5).
- Removed the `WPCOM_Legacy_Redirector` class, including the public `insert_legacy_redirect()`, `get_redirect_uri()`, and `get_redirect_post_id()` methods. See [UPGRADING.md](UPGRADING.md) for replacements.
- The WP-CLI command set has been redesigned. The old `wp wpcom-legacy-redirector` namespace is kept as a deprecated alias for `find-domains` and `import-from-meta` only; commands added in 2.0 are not aliased, and calling a removed command fails with an error that names its replacement. See [UPGRADING.md](UPGRADING.md) for the full old-to-new command mapping: `insert-redirect` is now `create` (validating by default), `import-from-csv` is now `import`, `export-to-csv` has been removed in favor of `list --limit=<n> --format=csv`, and `import-from-meta` flags are now kebab-case.
- On subdirectory multisites, redirect sources are stored relative to the subsite. A redirect for `example.com/blog/old-page` is now stored as `/old-page`, where 1.x stored `/blog/old-page`. Existing data is repathed automatically by the migration, but `list` output, CSV exports, and anything reading the stored source directly will see the shorter form.
- Redirect sources no longer keep a trailing slash: `/old-page` and `/old-page/` are one redirect, stored under the slash-less form. 1.x treated them as two, so covering both meant creating both. Existing rows are re-keyed by the migration; where a site stored both forms, an identical pair is merged and a pair pointing at different destinations is reported. See [UPGRADING.md](UPGRADING.md).

See [UPGRADING.md](UPGRADING.md) for the full migration guide.

### Added

- Admin UI for managing redirects: a list table with status views for viewing, adding, editing, deleting, and validating redirects, all gated on the new `manage_redirects` capability, in https://github.com/Automattic/legacy-redirector/pull/159 and https://github.com/Automattic/legacy-redirector/pull/132
- The Add/Edit Redirect form shows the site's home URL alongside the source field, so it is clear the path is read relative to that site. On a subsite at `example.com/blog`, a source of `/foo` means `example.com/blog/foo`, not `example.com/foo`.
- Full multisite/network support with per-site redirect management in https://github.com/Automattic/legacy-redirector/pull/159
- One-off migration of redirect data created by 1.x, covering the draft post status 1.x left on every redirect, the subsite prefix 1.x baked into stored source paths on subdirectory multisites, and destination URLs pointing back at the site itself (now stored in their relative, canonically encoded form). Where home is not the domain root, a relative destination is rebased to keep sending visitors where 1.x did, as 1.x read it from the domain and 2.0 reads it from home: on a site at `/sub`, `/sub/new` becomes `/new`, and `/new` becomes an absolute URL on your own host. Runs automatically in batches, or in one pass via the new `wp legacy-redirector migrate` command (`--dry-run` supported). A redirect whose write fails is kept for `migrate` to retry, and the Redirects screen says so until it has been.
- Redesigned WP-CLI command set: `create`, `get`, `list`, `update`, `delete`, `enable`, `disable`, `validate`, `test`, `import`, `find-domains`, and `migrate`. Commands that act on an existing redirect accept its ID or its source path, and all of them but `get` accept multiple redirects at once.
  - `create` validates the destination by default (`--skip-validation` to opt out, matching the UI), and `--porcelain` prints just the new redirect ID for scripting.
  - `get` and `list` accept `--fields` to limit output columns; `list --limit=<n> --format=csv` replaces `export-to-csv` (`--limit` defaults to 100), and `list --format=ids` can be piped into `delete`.
  - `list --duplicates` lists the redirects the migration disabled because, once normalized, they share a source with a live redirect that points somewhere else, with both destinations side by side. It marks those whose spelling no browser could ever have requested under 1.x, which can simply be deleted, and the admin shows the same list as a Duplicate sources view, with the choices spelled out. A disabled duplicate can't be enabled while the live redirect has its source.
  - `delete` takes multiple redirects behind a single confirmation (or `--yes`). `enable` and `disable` take multiple redirects too, and do not ask.
  - `validate` checks redirects' stored details without requesting anything: every redirect when none are named, or just the ones given (`wp legacy-redirector validate /path 123`). It prints each finding with what to do about it, and records the result, so the admin "Has issues" view, the menu badge and `list --has-issues` stay in step. It changes no redirect: almost no problem has a fix the plugin can safely apply.
  - `test` checks named redirects live, requesting the destination and the source to see whether the redirect fires, and records nothing. A request that times out or meets a server error is reported as inconclusive rather than broken. Requests use `wp_safe_remote_get()`, so stored URLs cannot be used to probe loopback, private, or reserved addresses (SSRF); testing destinations on other internal hosts requires opting in via the `http_request_host_is_external` filter, as described in [docs/configuration.md](docs/configuration.md#testing-destinations-on-internal-hosts).
  - `import` replaces `import-from-csv`, reads from STDIN (`import -`), supports `--mode=upsert` and `--verbose`, and round-trips a status column so enabled/disabled state survives export and import. A first row with a `from` or `to` cell is read as a header, ignoring a byte order mark, and the columns are found by name, so `list --format=csv` output can be imported unedited, with any `--fields` that include `from` and `to`. Where 1.x exited 0 however many rows failed, a live import now exits with status 1 if any row fails, after importing the rows that succeeded. A row that matches its existing redirect is skipped, so re-running an unchanged CSV is a no-op, while one whose source already redirects elsewhere is an error that suggests `--mode=upsert`.
  - `find-domains` lists the domains redirects point at, with `--format` (including a `count` format).
  - The `json`, `csv`, `yaml`, `ids`, and `count` formats print only the structured value on STDOUT, so an empty JSON result is `[]`; headings, summaries, and "nothing found" sentences are printed for the table format only.
  - A command given several redirects warns about each one it cannot find or act on, acts on the rest, and then exits with status 1, `validate` and `test` included.
  - `list --has-issues` lists the redirects the background check flagged, optionally just the problems or just the warnings.
- A background check of every redirect's stored details, so problems surface without anyone looking for them. It spends a budgeted few seconds every five minutes (`legacy_redirector_background_audit_seconds`, `0` to turn it off) working through the table in ID order, and starts a new pass at most daily. It flags each redirect it finds a problem with: the list screen's "Has issues" view shows the flagged redirects, the Redirects menu shows how many have problems, and the **Validate all redirects** button runs the same check from the browser. A redirect to a post by ID is flagged the moment that post is unpublished, trashed or deleted, and cleared when it is published again, without waiting for the pass. No URLs are requested in the background.
- Deleting the plugin from the Plugins screen clears the background check's bookkeeping, on every site of a network. Redirects, the migration's options and the `manage_redirects` capability are kept on purpose; [docs/configuration.md](docs/configuration.md#uninstalling) lists them and how to remove them.
- Every finding says what to do about it: restore the post, point the redirect elsewhere, allow the host in code, and so on. The Health column shows it when a finding is opened, by mouse, keyboard or touch, and the Test action, notices, `validate`, `test`, and the abilities show it alongside each finding.
- Abilities API registrations on WordPress 6.9 and later, so MCP clients can create, read, update, enable, disable, delete, validate, and test redirects, and list the external domains redirects point at. Every ability requires the `manage_redirects` capability and goes through the same services as the admin screens and WP-CLI. `create-redirect` and `update-redirect` return the same warnings `create` prints, such as a possible loop.
- `legacy_redirector_destination_url` filter, the counterpart to `legacy_redirector_request_path`, for altering the resolved destination before the redirect is performed. Returning an empty string cancels the redirect.
- `Cache-Control: max-age` header on redirect responses, so browsers no longer cache 301s indefinitely. Defaults to one day for 301s and one minute otherwise, filterable via `legacy_redirector_redirect_max_age` (return `0` to suppress the header). Logged-in users never get the header, so their redirects keep WordPress's no-cache headers.
- Warnings for redirect sources on paths WordPress itself serves (`/wp-admin`, `/wp-login.php` and the other root `wp-*.php` files, `/xmlrpc.php`, and anything under `/wp-json`, `/wp-content` or `/wp-includes`). Such a redirect lies dormant while the path works but answers it the moment it 404s, which for `/wp-admin` can lock you out of the dashboard. `create`, `update`, and `import` warn, the Add/Edit Redirect form warns as soon as the source field loses focus (before anything is saved) and again whenever such a redirect is opened, and `validate` reports them as warnings. They are not refused, since a migrated site can have genuine legacy URLs there.
- Warnings for redirect sources that a published post or page already answers, found without a request wherever the stored details are checked: the Health column, `validate`, the background check, the `validate-redirects` ability, `create`, `update`, and `import`, and the Add/Edit Redirect form as the source field loses focus. Redirects only answer 404s, so such a redirect lies dormant until the content goes. Previously only a live test could tell.
- Progress bar and `--verbose` flag for the `import-from-meta` command.
- Complete DDD (Domain-Driven Design) architecture with Domain, Application, and Infrastructure layers in https://github.com/Automattic/legacy-redirector/pull/159
- Development tooling: Behat end-to-end tests in https://github.com/Automattic/legacy-redirector/pull/118, wp-env configuration for local development, WPCS and VIPCS coding standards enforced in CI in https://github.com/Automattic/legacy-redirector/pull/119, and split unit and integration test suites.
- GPL v2 LICENSE file, CONTRIBUTING.md, and an expanded README covering usage examples and architecture, in https://github.com/Automattic/legacy-redirector/pull/157

### Changed

- Filters are now prefixed `legacy_redirector_` rather than `wpcom_legacy_redirector_`. The four filters that shipped in 1.3.0 keep working under their old names via `apply_filters_deprecated()`, which warns only when a callback is actually attached. The deprecated filter runs first and its result feeds the current one, so a caller that has migrated is not overridden by a stale callback on the old name.

  | Deprecated filter | Current filter |
  |-------------------|----------------|
  | `wpcom_legacy_redirector_request_path` | `legacy_redirector_request_path` |
  | `wpcom_legacy_redirector_redirect_status` | `legacy_redirector_redirect_status` |
  | `wpcom_legacy_redirector_preserve_query_params` | `legacy_redirector_preserve_query_params` |
  | `wpcom_legacy_redirector_allow_insert` | `legacy_redirector_allow_insert` |

  `legacy_redirector_destination_url`, `legacy_redirector_redirect_max_age`, `legacy_redirector_check_destination_reachability`, and `legacy_redirector_background_audit_seconds` are new in 2.0 and have no deprecated alias.
- The WP-CLI namespace is now `wp legacy-redirector`. The old `wp wpcom-legacy-redirector` namespace is still registered for `find-domains` and `import-from-meta` only, and prints a deprecation warning to STDERR, so their piped `--format` output is unaffected. Runbooks using any other command need updating.
- The `legacy_redirector_redirect_status` filter now validates its result: values that are not a valid HTTP redirect status code (301, 302, 303, 307, 308) are replaced with the default 301 instead of being passed to `wp_safe_redirect()`. The Cache-Control max-age default also now treats 308 as permanent (one day), not just 301.
- Redirect creation is now allowed for any user with the `manage_redirects` capability, wherever the request arrives from — including the REST API and Abilities/MCP clients. Previously the gate allowed WP-CLI and any admin-context request regardless of capability, and blocked everything else (including capable users) unless the `legacy_redirector_allow_insert` filter opted in. The filter still governs creation from contexts with no capable user, such as unauthenticated front-end code.
- Only enabled (published) redirects are served, so a redirect can be paused by disabling it rather than deleted, in https://github.com/Automattic/legacy-redirector/pull/154
- Trashing or deleting a redirect frees its source for a new redirect straight away, including on sites with a persistent object cache. 1.x kept a trashed redirect on its source, and its lookup cache entry outlived a delete.
- Internal destinations are stored in one canonical form whatever was typed: absolute URLs pointing at this site become relative, and `/café` and `/caf%C3%A9` both store as `/café` (the path and fragment are decoded, apart from escapes such as `%2F` and `%3F` whose decoded form would mean something else; the query keeps its percent-encoding, since its values have sub-structure a decode would corrupt). 1.x stored whichever spelling was entered, so one target could be two different strings; the migration rewrites existing rows to match.
- External redirect destinations are refused at creation time unless the site allows the host via the `allowed_redirect_hosts` filter, with an error naming the domain. 1.x accepted them silently and then sent every visitor to `wp_safe_redirect()`'s fallback, `admin_url()` — so a redirect that looked fine in the admin screen quietly bounced visitors to the login page. A stored destination whose host is no longer allowed now leaves the 404 in place rather than bouncing to the admin.
- Use `wp legacy-redirector find-domains` to list the domains existing redirects point at when populating the filter.
- Source paths containing non-ASCII or percent-encoded characters are matched correctly, in https://github.com/Automattic/legacy-redirector/pull/102, including where home is not the domain root — a source saved for `example.com/日本/ページ` resolves for the percent-encoded path a browser actually requests. The spellings of one path now find the same redirect, where 1.x compared the text left by `esc_url_raw()`, and the migration re-keys existing sources so a 1.x redirect stored encoded, or with a `+` or a space, keeps working. Escapes whose decoded form would change the meaning stay distinct (`%2F`, `%3F`, `%23` and `%25`, plus `%26`, `%3D` and `%2B` in a query string), and a `+` in a path is a literal plus, so `/tag/one+two` is not confused with `/tag/one two`. Matching no longer depends on the server's locale either: every URL the plugin parses now goes through a UTF-8 safe parser, where PHP's own `parse_url()` corrupts raw multibyte bytes on hosts whose `LC_CTYPE` treats the C1 range as control characters.
- `import-from-meta`: flags renamed to kebab-case (`--meta_key` is now `--meta-key`, `--skip_dupes` is now the plain flag `--skip-dupes`, and `--dry_run` is now `--dry-run`), rows that fail to import are reported rather than silently swallowed, a live run exits with status 1 when any row fails, an error is returned when the meta key matches no redirects, a dry run checks each row as a live run would rather than checking nothing, `--end` is honored exactly where 1.x read on to the end of a 1,000-row page, and the batch query is faster. Rows are read in the order they were added rather than by post ID, which costs the same at the end of a large key as at the start, and reads each row exactly once: 1.x could repeat or skip a row where a post held the key more than once and its rows fell either side of a page boundary. `--start` and `--end` count positions in that order.
- The `X-Redirect-By` header replaces 1.3.0's custom `X-legacy-redirect: HIT` header, so anything watching for the old header needs updating, in https://github.com/Automattic/legacy-redirector/pull/70
- Redirect post type arguments tightened, and the post type excluded from site search in https://github.com/Automattic/legacy-redirector/pull/67 and https://github.com/Automattic/legacy-redirector/pull/45, and from ElasticPress indexing.
- `WP_CLI::error` halts the operation on a failed insert, rather than continuing.
- Improved terminology to be more inclusive in https://github.com/Automattic/legacy-redirector/pull/78

### Fixed

- A redirect created for `/old-page` now also fires for a request to `/old-page/`, and vice versa. 1.x required an exact match, so the documented workaround was to store both forms. Reported in https://github.com/Automattic/legacy-redirector/issues/50; the approach follows the analysis by @bdtech in that thread and in https://github.com/Automattic/legacy-redirector/pull/54
- Negative ("no redirect exists") object cache entries now expire after five minutes. 1.x cached them indefinitely, so 404 traffic could fill the object cache with permanent entries.
- Large imports no longer grow in memory with every row. `import` and `import-from-meta` now clear WP-CLI's in-memory object cache every 100 rows; 1.x guarded that cleanup with a global function that does not exist on VIP, so it never ran. A dry run also no longer pauses for a second every 100 rows, since it writes nothing.
- CSV import no longer truncates rows longer than 2,000 bytes. 1.x cut the line at that limit, silently storing a shortened destination and reporting the leftover fragment as a separate row with a missing destination. Long destinations, typically ones carrying campaign parameters, now import exactly as written.
- Ampersands in a redirect saved by a user without `unfiltered_html`, which on VIP is everyone, are stored as typed. 1.x let WordPress's HTML filter write each `&` as `&amp;`, so the redirect sent visitors to the escaped URL (`/new?a=1&amp;b=2`, whose query has a parameter named `amp;b`) and the admin showed the escaped source. The migration repairs existing redirects.
- A redirect whose source has a query string keeps firing when the request also carries a parameter preserved by `legacy_redirector_preserve_query_params`. 1.x rebuilt the rest of the query while removing the preserved parameter, re-spelling dotted names (`a.b` as `a_b`), array syntax (`x[]` as `x[0]`) and repeated keys, so the lookup missed and the request fell through to a 404. Only the preserved parameter is now taken out; the rest of the query is left as it arrived.
- Parameters preserved by `legacy_redirector_preserve_query_params` are percent-encoded when added to the destination. 1.x added them decoded, so a preserved value containing `&`, `=`, `#` or `+` was split or altered on the way, and could set other parameters on the destination.

### Removed

- `insert-redirect` CLI command; use `create` instead.
- `import-from-csv` CLI command; use `import <file>` instead.
- `export-to-csv` CLI command. It never appeared in a tagged 1.x release, but has been on `develop` since 2019: use `list --limit=<n> --format=csv` instead, or `list --has-issues --limit=<n> --format=csv` for the redirects with problems or warnings. `--limit` defaults to 100.
- Obsolete Travis CI configuration in https://github.com/Automattic/legacy-redirector/pull/156

## [1.3.0] - 2017-07-21

### Added

- `wpcom_legacy_redirector_preserve_query_params` filter to allow for the safelisting of params that should be passed through to the redirected URL.

### Changed

- Updated logic to check `wp_parse_url()` query component as the Request value will not be set for test purposes.
- Updated unit tests.

### Fixed

- Fix "Undefined variable $row at line 98" PHP notice.

## [1.2.0] - 2016-07-07

### Added

- Composer support
- `wpcom_legacy_redirector_redirect_status` filter for redirect status code (props spacedmonkey)
- `wpcom_legacy_redirector_allow_insert` filter to enable inserts outside of WP-CLI.

### Fixed

- Reset cache when a redirect post does not exist.
- Fix for WP-CLI check.

## [1.1.0] - 2016-03-29

### Added

- Unit tests

### Fixed

- Fix bug with query string URLs

## 1.0.0 - 2016-02-27

Initial release.

[2.0.0-rc.1]: https://github.com/Automattic/legacy-redirector/compare/1.3.0...2.0.0-rc.1
[1.3.0]: https://github.com/Automattic/legacy-redirector/compare/1.2.0...1.3.0
[1.2.0]: https://github.com/Automattic/legacy-redirector/compare/1.1.0...1.2.0
[1.1.0]: https://github.com/Automattic/legacy-redirector/compare/1.0.0...1.1.0
