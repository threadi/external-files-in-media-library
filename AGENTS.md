# AGENTS.md

Instructions for AI coding agents working on the **External files in Media Library** WordPress plugin repository (`threadi/external-files-in-media-library`).

This file is for **plugin development** in this repository. It is not end-user documentation.

## Skills in this repository

| Skill | For |
|-------|-----|
| `skills/external-files-in-media-library/` | Assistants helping site operators to use the plugin (not for development) |
| `skills/external-files-in-media-library-developer/` | Developers who extend the plugin from their own code (hooks, services, REST, WP-CLI, abilities) |
| `skills/external-files-in-media-library-code-review/` | Reviewing the code of this plugin topic by topic with a fixed checklist |

Run the review skill after larger changes. It lists the problems which came back before.

## Project overview

The plugin lets the media library of WordPress use files which are not stored in the uploads directory:

- **Import:** add files by their URL or from a service (HTTP, FTP, SFTP, local directory, Dropbox, YouTube, Vimeo, Imgur, another WordPress site, ZIP, URL lists, a multisite blog; with extensions AWS S3 and S3-compatible storages, Google Cloud Storage, Google Drive, WebDAV). The files stay on their external source and are delivered via a **proxy** of the website or directly.
- **Synchronization:** directories saved as **external sources** (taxonomy terms) are synchronized on a schedule.
- **Export (offloading):** uploads and existing files are exported to external sources and used as external files afterwards, together with their image sizes and their original image. Local URLs in contents keep working. Everything can be restored as normal local files.
- **Files in contents:** URLs of files on other servers are found in contents and replaced in the output by the files of the media library. The contents are never changed.
- **Migration** from other offload plugins (WP Offload Media, Advanced Media Offloader, Stowaway, Offload Media – Cloud Storage).
- **Private files**, credentials via constants, protection of copies of the website, REST API, abilities (AI/MCP), WP-CLI.

Text domain: `external-files-in-media-library`. Namespace: `ExternalFilesInMediaLibrary\`. Main file: `external-files-in-media-library.php`. Hook prefix: `efml_` (older hooks `eml_` are deprecated). Option prefix: `eml_` (newer ones `efml_`).

## Requirements

- PHP >= 8.2
- WordPress >= 6.2 (plugin header), tested up to 7.2; ClassicPress 2.0
- Composer (Mozart copies selected dependencies into `app/Dependencies/`)
- Node/npm for the block, the command palette and the admin scripts

## Setup

```bash
composer install          # also runs mozart compose + dump-autoload
npm install
npm run build
```

Or `task prepare` (Taskfile) or Ant in `build/` (see `readme.md`). Activate the plugin in a local WordPress after the build.

The autoloader is class-map based: after adding a class run `composer dump-autoload`.

## Commands

```bash
composer test-install     # WordPress test suite (see the arguments in composer.json)
composer test             # PHPUnit
composer test-parallel    # all PHPUnit tests in two parts at the same time, faster (bin/run-tests-parallel.sh)
composer test-multisite   # multisite tests
composer test-coverage    # PHPUnit with the coverage as text (needs pcov)
composer test-coverage-full  # coverage of single site and multisite, merged (coverage/, see bin/coverage-merge.php)
bin/test-servers.sh       # FTP, FTPS, SFTP and HTTP test servers (tests without them are skipped; SFTP needs ext-ssh2)
vendor/bin/phpstan analyse
vendor/bin/phpcs .
vendor/bin/phpcbf .
npx playwright test       # end-to-end tests in tests/Playwright/ (uses the WordPress of "composer test-install", otherwise the Playground)
composer test-install-live   # test suite incl. the extensions (bin/install-addons.sh, settings in .env.live)
composer test-live           # live tests with real accounts (tests/Live/, credentials in .env.live, docs/live-tests.md)
composer test-live-e2e       # Playwright live tests against the development website (tests/Live/Playwright/)
task release -- x.y.z     # checks and the release ZIP (bin/build-release.sh)
```

## Layout

| Path | Role |
|------|------|
| `external-files-in-media-library.php` | Bootstrap, constants `EFML_PLUGIN`, `EFML_PLUGIN_VERSION` |
| `inc/constants.php` | Further constants (e.g. `EFML_CAP_NAME`) |
| `app/Plugin/` | Init, install, update, uninstall, settings, setup (quickstart), intro, roles and capability sets, schedules, log, statistics, WP-CLI (`Cli.php`), site copy protection (`Site_Copy.php`), tables for log and queue |
| `app/ExternalFiles/` | The external file (`File`, `Files`), file types, import, protocols, results, proxy, export (`Export`, `Export_Base`), image sizes (`Sizes`), local URLs (`Local_Urls`), restore (`Restore`), uploads with client-side sizes (`Client_Uploads`), migrations, private files, synchronization, background runs (`Import_Runs`), files in contents (`Content_*`), REST, abilities |
| `app/ExternalFiles/Extensions/` | Optional features of import, sync and export (queue, real import, dates, size limits, export by file type or size, ZIP, …) |
| `app/Services/` | Services (tiles in "Add external files"), each with protocol and optional export object (`app/Services/<Service>/Export.php`) |
| `app/ThirdParty/` | Integrations with other plugins (WooCommerce, Polylang, Elementor, folders plugins, Enable Media Replace, Instant Images, …) |
| `app/ThirdParty/PageBuilder/` | One class per editor or page builder (`Page_Builder_Base`): where it saves its data, how to decode them and the URL of its editor |
| `app/Dependencies/` | Mozart output (do not edit by hand) |
| `blocks/`, `src/`, `js/`, `admin/` | Block, command palette and admin scripts and styles |
| `docs/` | User and developer documentation in English and German (`*_de.md`); `docs/hooks.md` is generated |
| `tests/Unit/` | PHPUnit tests; `tests/Servers/` test servers; `tests/Playwright/` browser tests; `tests/Live/` live tests with real accounts (`services.json` lists the services and their keys in `.env.live`) |
| `skills/`, `AGENTS.md` | Instructions for AI agents; not part of the release ZIP |

## Domain model (keep this straight)

```
External source (term of the taxonomy `edlfw_archive` of easy-directory-listing, meta `type` = service)
   │  term metas: credentials (encrypted), path, efml_export, efml_export_url, …
   │
   ├── import / synchronization ──► Attachment (external file)
   │                                   metas: eml_external_file (URL), eml_fields, eml_service, …
   │
   └── export ◄── Attachment (local upload) ──► Attachment (exported file)
                                                metas: eml_exported_file, efml_export_sources,
                                                efml_export_sizes, efml_local_file, efml_local_sizes, …
```

- An attachment is an external file if `Files::get_instance()->get_file( $id )->is_valid()`. Read every value through the `File` object, not from the metas.
- `Files::get_meta_keys()` lists every meta of the plugin. **Add every new meta there**: restore, switch to local and uninstall rely on it.
- An exported file keeps the knowledge of its former local path (`Local_Urls`: `efml_local_file`, `efml_local_sizes`). Local URLs in contents are replaced during the output; the database is never changed.
- Image sizes of exported images: `Sizes` with the meta `efml_export_sizes` (`main` term and per term the sizes incl. `_original`).
- Files in contents: `Content_Scan` searches the saved data for URLs (opt-in, background, incremental) and saves them in the tables of `Content_Index`. `Content_Files` runs the actions (import, deliver, export, ignore). Only for active URLs `Content_Urls` replaces them in the output (whole page since WordPress 6.9, else the hooks of `Local_Urls`), `Content_Css` does this in copies of CSS files. The contents are never changed. The hosts of active URLs are in an autoloaded option: without one of them in the output, there is no query.
- Page builders must be readable while they are not active: never use their code in `Page_Builder_Base::decode()` or `is_used_by()`.
- Finding external files by URL: `Url_Index` (`Files::get_file_by_url()`, duplicate check of the protocols). Each external file has a protected post meta `_efml_url_<md5 of URL>` = 1, so the search uses the index on `meta_key` (WordPress has no index on `meta_value`). It follows `eml_external_file` via the hooks `added/updated/deleted_post_meta`; never write the URL via SQL. Older files are indexed in the background (`efml_url_index_backfill`), until then a miss falls back to the search by value.
- Former proxy URLs: contents keep the proxy URL of a file (e.g. `/emlproxy/image.jpg`) after it became a local file (real import, restore, migration revert). `Former_Proxy_Urls` saves its names in the proxy (title and former titles) as protected post meta `_efml_proxy_name_<md5 of name>` before `eml_external_file` is deleted, and the proxy redirects such requests (also sizes `-WxH`) with 302 to the actual URL. These meta are intentionally **not** in `Files::get_meta_keys()` (they must survive the removal of the plugin data from the file); they are removed with the attachment and during the uninstallation.
- Local working copies of exported images for image optimizers: `Working_Copies` with the meta `efml_working_copy` (`Import_Runs` types `working_copy` and `working_finish`). While a working copy is active, `get_attached_file()` returns the local file and the metadata contains `sizes`; `_wp_attached_file` stays the URL. Finishing hands the files to `Local_Work` (mode `optimize`): changed files are overwritten on the target under their names, new variants and backups (`Variants`, kind `backup`, optional `name`) are added. Optimizers report the end via `Image_Optimizer_Base::done()`.

## Principles (critical)

**1. Updates never break anything.** Nothing changed may cause errors for any user after an update. Check in every change and name it in the proposal: data and options of older versions, extensions in older versions (call new methods only via base class defaults or `method_exists()`), runs in cron, REST and WP-CLI before all services are loaded, saved settings must never be lost.

**2. Media are handled cleanly and the WordPress way.** A deleted file is deleted everywhere (locally, on every external source, sizes, variants, original, backups, cache, queue). Hundreds of uploads must all be exportable. Optimizations of other plugins are taken into account. Renaming by other plugins is possible.

**3. Privacy (GDPR) via the proxy.** The proxy prevents that external URLs are embedded in the website. Files and their sizes are never delivered directly from the external source unless the user disabled the proxy for this file type. Private files are always delivered via the proxy (or signed links), never with a public URL.

**4. Exported files are never lost.** Uninstall and reset restore exported files to their original path and never delete them on the external sources. A restore which does not fit into the time budget leaves the files exported.

**5. Copies of a website do nothing on external sources.** On a copy (`Site_Copy::is_blocked()`), nothing is exported or deleted on external sources and schedules are paused.

**6. No queries in normal requests.** The plugin stays unobtrusive: a request in the frontend or the backend without own pages must not query the database for this plugin. Settings get their default values saved once as autoloaded options (`Settings::save_missing_defaults()`); other options read in every request use `Helper::get_autoloaded_option()` (saves missing ones and changes non-autoloaded ones once) and are never deleted while the plugin is active; never save them with `autoload` false. Lists, counts and buttons in `add_settings()` are only loaded if `Settings::get_instance()->is_settings_request()`. Hints checked in every request use `Helper::delete_hint()` and `Helper::is_hint_unchanged()` instead of loading the hint (each missing transient is a query). Transients with expiration are not autoloaded: use an autoloaded option with a timestamp for checks in every request. Measure with Query Monitor (component of the plugin) after changes in hooks of `init`, `admin_init`, `current_screen` or the admin bar.

**7. Users profit without changing how they work in WordPress.** Ask for every addition: *can the user profit from it without changing their usual way of working in WordPress?* The plugin fits into the backend so unobtrusively, as if it were part of WordPress:

- **Extend the places WordPress already has.** Media library (list and grid, filters, columns, row and bulk actions, attachment details), upload screen and media modal, the block editor, "Settings", Site Health, the list of importers, the command palette. An own page only if no place of WordPress can hold the function (e.g. "Add External Files" with the directory browser); it goes below the matching menu of WordPress (Media, Settings, Plugins), never into an own top-level menu. Entries in the admin bar only while something runs or needs attention (progress, debug mode).
- **External files behave like local files.** The same actions, dialogs and results as for an upload (insert, edit, replace, delete, REST, WP-CLI). If a function of WordPress is not possible for a file, say why at that place instead of removing it without a word.
- **Use the interface of WordPress.** Markup and classes of WordPress (`wrap`, `notice`, `button`, list tables, `form-table`), `@wordpress/components` in scripts, Dashicons or `@wordpress/icons`, the colors of the admin color scheme (`var(--wp-admin-theme-color, #2271b1)`, no fixed accent color). No own design, fonts, logos or advertising on pages of WordPress; the name of the plugin appears only on its own pages.
- **Intended exceptions.** The author decided to keep these, although they contradict the rules above: do not report or change them, and do not add further ones without asking.
  - The review request: five stars beside the heading of the settings, the external sources and "Add External Files" (`admin/js.js`, gold `#d4af37` in `admin/style.css`), and the review link with stars in the row of this plugin in the list of plugins (`Admin::add_row_meta_links()`, `admin/public.css`). The setting "Hide begging for review" (`eml_hide_begging_for_review`) hides the stars beside the headings.
  - The name of the plugin in the footer of `upload.php` and `media-new.php` ("This page has been expanded by the plugin …", `Admin::show_plugin_hint_in_footer()`).
  - The hint "Supported by External Files in Media Library" in the rows of supported plugins in the list of plugins (`ThirdPartySupport::mark_supported_plugin()`, option `eml_mark_supported_plugins`, enabled by default).
  - The hint about an old PHP version as a dismissible notice on every page of the backend (`Admin::check_php()`) instead of a test in Site Health, as not every user looks into Site Health.
- **Useful without configuration.** A new feature works with its defaults; users who do not use it see nothing new. Existing users keep their behaviour after an update (principle 1); a new option which changes something visible is off for them.
- **Notices only where the user acts.** A hint appears on the page it belongs to (e.g. the media library or the settings of the plugin), is dismissible and disappears when its reason is gone. Checks of the environment (PHP version, file system, configuration) belong to Site Health; an admin notice on every page only if the plugin cannot work otherwise.
- **Scripts and styles only on the screens which need them**, never on every admin page (see also principle 6). The script for the command palette is the only one on every page, as the command palette of WordPress is available everywhere.
- **Words of WordPress.** Labels use the terms of WordPress ("Media Library", "Add New", "Bulk actions") and describe the result in the language of the user, not the technique.

## Export (critical)

- Entry points: upload (`Export::export_file_by_upload()` on `wp_generate_attachment_metadata` priority 20), "Export existing files" (background run of `Import_Runs`, type `export`), bulk action, REST, ability, WP-CLI. All end in `Export::export_file()`.
- The **main source** is exported first. If it cannot be used (`Export::get_export_source_problem()`), nothing is exported and the file stays local.
- An export object (`Export_Base`) per service: `export_file()`, `delete_exported_file()`, `supports_folders()`, `supports_private_files()`, `file_exists_on_target()`, `supports_sizes()`, `export_size()`, `delete_size()`. Extensions implement the same class. New methods need a default in `Export_Base` (principle 1).
- Sizes are exported in `Sizes::export_sizes()` before `save_as_exported()`. Local files are removed in `Export::update_attachment_metadata()` only below the uploads directory.
- Uploads whose sizes are created in the browser (WordPress 7.1, `generate_sub_sizes=false`) wait for `/finalize` (`Client_Uploads`).
- Background export uses the queue (`eml_queue`) and `Import_Runs`.
- Open tasks: re-export after editing (P17), fast background export (P18), optimizers (P19), deletion everywhere (P34), reliable upload export with retries and delay when optimizers are active (P35), renaming (P36).

## Delivery (critical)

- URLs come from `File::get_url()`; `get_url( true )` is the unproxied URL for internal use only. `File::get_public_url()` maps exported non-private files to the public URL of their external source.
- `File::is_proxy_required()` is true for private files and non-HTTP URLs. Do not add a way around it.
- The proxy (`Proxy`, slug `emlproxy`) delivers files and sizes (`-WxH`) from its cache; `Sizes::cache_size()` loads an exported size, otherwise a size is created from the cached original.
- `srcset` for exported images comes from `Sizes::add_sizes_to_srcset_meta()` and `Sizes::add_srcset_to_content_image()`.
- Protocols of services (`efml_protocols`) are registered in every request, also for visitors: the proxy needs them for private and non-HTTP files, exports of uploads need them for users without the capability of the service. Never register them only behind a capability check. Imports check the capability via `Protocol_Base::is_import_allowed_for_user()` in `Import::add_url()`; protocols of services override it (usually with `Service_Base::is_import_permitted()`).
- The access data for a file always come from the file, never from the actual user: e.g. Dropbox with one connection per user uses the connection of the owner of the external source of the file (`DropBox::get_owner_of_file()`, `get_owner_of_source()`, `get_client_for_user()`), also for visitors, in cron and for other users. The protocol of a file knows it via `Protocol_Base::get_external_file()` (set in `Protocols::get_protocol_object_for_external_file()`); exports pass the external source in `$credentials['term_id']`.

## Restore and uninstall

- `Restore` downloads exported files to their original path, creates the sizes again with their former names and removes all metas of the plugin. Runs in the background (`Import_Runs`, type `localize`).
- `Uninstall` and the reset in the settings restore first (`Restore::restore_until()`), never delete exported files, and abort the reset if not everything could be restored (unless forced).

## Coding conventions

- ABSPATH guard on PHP files; singletons via `get_instance()`; typed properties and return types.
- WordPress Coding Standards (`phpcs.xml.dist`), PHPStan level as configured in `phpstan.neon`.
- Every user-facing text translatable with the text domain, `translators:` comments for placeholders.
- **Hooks of other plugins only in `app/ThirdParty/`** (rule of the author): every use of a hook or function of another plugin goes into its own class `app/ThirdParty/<Plugin>.php` (registered in `ThirdPartySupport::get_third_party_support()`, active only if the plugin is active). The central classes offer public methods for it (e.g. `Local_Work::open()`), they never contain code for a specific plugin.
- Every new hook gets a DocBlock (`docs/hooks.md` is generated from them). Prefix `efml_`.
- **Permissions of every action:** every AJAX, `admin_action_*`, REST and ability entry checks the nonce (not for abilities/REST with their own authentication) and the capability of the function (`EFML_CAP_NAME`, `efml_cap_tools_<tool>`, `efml_cap_<service>`), and for a single file `edit_post` or `delete_post`, for an external source `Directory_Listing::is_source_allowed_for_current_user()`. Actions of the settings, which work with all files or change settings, also require the capability of the settings (`Export::is_settings_action_allowed()`, `Queue::is_queue_action_allowed()`). Users on the list "Prevent access for these users" lose all these capabilities (`Roles::check_user_cap()`), so check capabilities only via `current_user_can()`.
- **Encryption with context:** every value is encrypted and decrypted via `easyDirectoryListingForWordPress\Crypt` with a fixed context naming its purpose, e.g. `option:<name>`, `usermeta:efml_<name>`, `attachment_fields` (`File::FIELDS_CONTEXT`), `term_fields`, `import_run_fields`, `queue_fields`. Never an ID (it changes on export/import or duplication) and never anything secret. `decrypt()` with a context reads values saved without context (older versions) without reporting an error. Settings use `Crypt::get_instance()->get_save_callback( $context )` and `get_read_callback( $context )`. User settings of services of extensions use a context only if the service returns true in `is_crypt_context_supported()`, as older extensions read them without context.
- Changelog: every change in `changelog.md` under the next version (Added, Changed, Fixed). No entry for a fix of a feature which was never released; change the entry of that feature instead.
- Documentation in `docs/*.md` and `docs/*_de.md` with the same content. Exception: `docs/hooks.md` is generated from the DocBlocks in English by the GitHub workflow "Hook documentation" and has no German version; do not edit or generate it in a change.

## Tests

- PHPUnit with the WordPress test suite, described in `docs/tests.md` (running, coverage, helpers). Base class `tests/externalFilesTests.php`; its `tear_down()` resets the cache of `File_Types`.
- Tests must also pass in a full run, not only alone: IDs are reused after the rollback of each test; constants defined by other tests (e.g. `EFML_URL_IMPORT_RUNNING`) persist in the process — such tests run with `@runTestsInSeparateProcesses`.
- Tests with FTP/SFTP/HTTP need the test servers (`bin/test-servers.sh`), otherwise they are skipped. The SFTP tests need the PHP extension `ssh2` in addition.
- **Values of requests:** the plugin reads them via `ExternalFilesInMediaLibrary\Plugin\Request::get()` (same parameters as `filter_input()`), never via `filter_input()` directly: on the command line `filter_input()` sees no values, so handlers could not be tested. During a request `Request::get()` uses only `filter_input()`; tests set the values via `Request::set_test_values()` (only possible with the constant `EFML_PHPUNIT` of `tests/bootstrap.php`), they are filtered with the same filter via `filter_var()`. The check of the nonce stays in the handler.
- **Handlers of requests:** test AJAX handlers via `call_ajax()` (returns the output, the end via `wp_die()` and the JSON response) and handlers of `admin_action_`/`admin_post_` via `call_request()` (returns the redirect) of `tests/externalFilesTests.php`.
- **WP-CLI:** `tests/Fakes/WP_CLI.php` and `tests/Fakes/WP_CLI_Utils.php` are minimal versions of WP-CLI, which collect the messages; `WP_CLI::error()` ends a command with `WP_CLI_Fake_Error`. Load them only in tests with `@runTestsInSeparateProcesses` (see `tests/Unit/Plugin/CliCommands.php`).
- **Export to a local directory:** `tests/LocalExportTrait.php` creates a local directory as external source with enabled export (`enable_local_export()` in `set_up()`, `disable_local_export()` in `tear_down()`).
- **Files in contents:** `tests/ContentFilesTrait.php` searches the contents, creates external images without a request and activates the replacement of a URL (`deliver()`).
- **Plugins of other developers:** simulate them as active via the filter `option_active_plugins` (and register their taxonomies), then call `init()` of the integration (see `tests/Unit/ThirdParty/ActivatedIntegrations.php`).
- Each fixed problem gets a test which fails without the fix. Compare a full run with the run before the change: no new failures.
- **Test like a website runs, not like the test environment.** PHPUnit runs on the command line: `wp_doing_ajax()` is false, no user is logged in, and hooks, which the plugin only registers under a condition during its initialization (e.g. `Synchronization::init()` only with `eml_sync` enabled), are missing. Code with branches for these conditions is therefore not tested unless the test creates them:
  - Use the settings of a new installation. Do not switch off an option to make a test pass (e.g. the protection of synchronized files against deletion): that hides problems, which every user has.
  - Register hooks like a request does it: set the options and call `init()` of the object, instead of adding single callbacks by hand. `WP_UnitTestCase` restores all hooks after each test.
  - Run flows, which users start in the backend, also as AJAX request (`wp_doing_ajax`) with an administrator, and scheduled flows via cron (`wp_doing_cron`) without user. Search the changed code for `wp_doing_ajax()`, `wp_doing_cron()`, `is_admin()` and `current_user_can()` and test both sides of each branch.
- **Synchronizations** use `tests/SynchronizationTrait.php`: `enable_synchronization()` (settings of a new installation and the hooks of the synchronization), the data provider `provide_sync_requests` (started in the backend via AJAX and scheduled via cron) and `run_sync()`. Each test synchronizes at least twice with a change of the external source between: delete one file, add one, keep one. Check that the kept file is still the same attachment (same ID), the deleted one is removed and the new one is imported. Directories with subdirectories need a file in a subdirectory among the changed and the kept files, if the service synchronizes subdirectories. A new service, which supports the synchronization, gets such a test.
- Live tests (`tests/Live/`) use real accounts from `.env.live` (never commit it). A new service or a new constant of a service is added to `tests/Live/services.json` and `.env.live.example`, so the live tests and the plugin EFML Dev Credentials know it.

## Do not

- Delete anything without asking the author first: files, branches, attachments, external sources, options, tables, the test database.
- Deliver an external URL where principle 3 requires the proxy.
- Add an own top-level menu, an own design, advertising or review requests on pages of WordPress, or notices on every admin page for something which belongs to a single page or to Site Health (principle 7, except its intended exceptions).
- Delete exported files on uninstall, reset or on a copy of the website.
- Read or write the metas of an external file directly where `File` offers a method.
- Add a meta without adding it to `Files::get_meta_keys()`.
- Call a new method of an export object or service of an extension without a default in the base class.
- Change `vendor/threadi/*` or `app/Dependencies/` here; change the library in its own repository.
- Commit credentials or `build/build.properties`.
- Ship `AGENTS.md` or `skills/` in the plugin ZIP: `bin/build-release.sh` lists the shipped paths explicitly.

## Human docs

Product docs: https://plugins.thomaszwirner.de/en/external-files-in-the-media-library/
Documentation in this repository: `docs/`. Contribution process: `CONTRIBUTING.md`. Setup and release: `readme.md`.
