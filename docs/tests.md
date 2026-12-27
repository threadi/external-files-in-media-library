# Unit tests

The unit tests check the plugin with PHPUnit in a WordPress of its own (the WordPress test suite). This page explains
how to run them, how to measure the coverage and which helpers exist for new tests. The installation of the test
environment is described in the [readme](../readme.md#php-unit-tests). Tests with real accounts of the services are
described in [Live tests](live-tests.md).

## Run the tests

```bash
composer test-install          # once: the WordPress of the tests and its database
bin/test-servers.sh start      # optional: FTP, FTPS, SFTP and HTTP servers on 127.0.0.1
composer test                  # all tests of a single website
composer test-multisite        # the tests for multisites (their names contain "Multisite")
bin/test-servers.sh stop
```

- Without the test servers, the tests for FTP, FTPS, SFTP and HTTP are skipped. The SFTP tests also need the PHP
  extension `ssh2`. `composer test -- -v` shows why tests were skipped.
- The directory for the files of the servers can be changed with `EFML_TEST_SERVERS_DIR`, the ports with the variables
  named in `bin/test-servers.sh`.
- `ManyFilesTrait` tests directories with many files. Their count is set with `EFML_TEST_LIST_COUNT` (default 10000) and
  `EFML_TEST_IMPORT_COUNT` (default 300).
- A single file: `vendor/bin/phpunit tests/Unit/Plugin/Update.php`, a single test additionally with
  `--filter test_run_without_newer_version`.

A change is finished when the whole run has no new failures compared with the run before the change. Tests must also
pass in the whole run, not only alone.

## Coverage

Both commands need the PHP extension pcov (e.g. on Debian: `apt install php-pcov`).

| Command | Result |
|---|---|
| `composer test-coverage` | coverage of the tests of a single website as text in the terminal |
| `composer test-coverage-full` | coverage of the tests of a single website and of the tests for multisites, merged: summary in the terminal, `coverage/clover.xml` and the HTML report in `coverage/html/` |

`composer test-coverage-full` saves the coverage of each run in `coverage/*.cov` and merges them with
`bin/coverage-merge.php`. Start the test servers before, otherwise the code for FTP, SFTP and HTTP is not covered.
The GitHub workflow "Testing" runs it in the job "coverage" and shows the summary in the overview of the job.

The coverage includes only `app/` without `app/Dependencies/`. Files, which no test loads, count as not covered.

## Structure

| Path | Content |
|---|---|
| `tests/bootstrap.php` | loads the WordPress of the tests and the plugin, defines `EFML_PHPUNIT` |
| `tests/externalFilesTests.php` | base class of all tests |
| `tests/Unit/` | the tests, sorted like `app/` (`ExternalFiles`, `Plugin`, `Services`, `ThirdParty`, `Servers`, `Scenarios`) |
| `tests/Data/` | files for the tests |
| `tests/Fakes/` | minimal versions of WP-CLI |
| `tests/Servers/` | the scripts of the test servers |
| `tests/*Trait.php` | shared parts of tests (see below) |
| `tests/Live/` | live tests with real accounts, see [Live tests](live-tests.md) |
| `tests/Playwright/` | end-to-end tests in the browser, see the [readme](../readme.md#playwright) |

## Base class

Each test extends `ExternalFilesInMediaLibrary\Tests\externalFilesTests`. It

- answers the HTTP requests for the test files on `example.com` and fails the test on any other external request,
- keeps `TRUNCATE TABLE` in the transaction of the test and restores options, which a test has saved permanently,
- deletes the directories, which a test has created on the test servers,
- forgets the cached file types and the values of requests of the test (see below),
- offers the helpers below.

| Helper | Use |
|---|---|
| `get_test_file( $type, $protocol )` / `get_faulty_test_file()` | URL or path of a test file, e.g. `get_test_file( 'pdf', 'http' )` |
| `replace_http_mock( $callback )` / `restore_http_mock()` | own answers for HTTP requests of a test class; `get_http_response()` creates an answer with status, headers and body |
| `call_ajax( $handler, $post, $get )` | runs an AJAX handler like a request: returns the output, the end via `wp_die()` and the JSON answer |
| `call_request( $handler, $get, $post )` | runs a handler of a form (e.g. `admin_action_…`): returns the redirect and the end via `wp_die()` |
| `get_media_file_count()` | number of files in the media library |

## Values of requests

The plugin reads values of requests only via `ExternalFilesInMediaLibrary\Plugin\Request::get()`, with the same
parameters as `filter_input()`. During a request it uses only `filter_input()`. On the command line `filter_input()`
sees no values, so tests set them:

```php
Request::set_test_values( INPUT_GET, array( 'method' => 'rest' ) );
```

The values are filtered with the same filter via `filter_var()`. This is only possible with the constant
`EFML_PHPUNIT` of `tests/bootstrap.php`. The base class removes them after each test. `call_ajax()` and
`call_request()` set them, too.

## Test like a website runs

PHPUnit runs on the command line: no user is logged in, `wp_doing_ajax()` is false and hooks, which the plugin only
registers under a condition, are missing.

- Use the settings of a new installation. Do not switch off an option only to make a test pass.
- Register hooks like a request: set the options and call `init()` of the object.
- Run flows of the backend as AJAX request with an administrator (`call_ajax()`) and scheduled flows via cron without
  user.
- Test both sides of each branch with `wp_doing_ajax()`, `wp_doing_cron()`, `is_admin()` and `current_user_can()`.
- Each fixed problem gets a test, which fails without the fix.

## Own processes

Constants, which the plugin defines during a request (e.g. `EFML_URL_IMPORT_RUNNING`), and settings, which are
registered only once per process, persist for the rest of the run. Tests depending on them run in their own process:

```php
/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class AddUrlsViaRequest extends externalFilesTests {
```

## Shared parts

| Trait or file | Use |
|---|---|
| `LocalExportTrait` | a local directory as external source with enabled export: `enable_local_export( $options, $prefix )` in `set_up()`, `disable_local_export()` in `tear_down()`. Tests with their own settings of the export only create the source with `add_local_export_source( $prefix )`. |
| `SynchronizationTrait` | settings and hooks of the synchronization (`enable_synchronization()`), the data provider `provide_sync_requests` (via AJAX and via cron) and `run_sync()` |
| `SubdirectoriesSyncTrait` | synchronization of subdirectories for each protocol with own listing of directories |
| `AbilitiesTrait` | runs abilities like an AI agent (`run_ability( 'name', $input )`, `assert_error()`). `AbilitiesCompleteness.php` fails, if an ability has no such test or no documentation or if a WP-CLI command has neither an ability nor a reason, why there is none. |
| `ManyFilesTrait` | directories with many files on the test servers |
| `TestServers` (class) | access to the test servers, skips the test without them |
| `StreamWrapperSpy` (class) | records the access to a stream protocol (e.g. `ftp://`) instead of connecting |
| `tests/Fakes/WP_CLI.php`, `WP_CLI_Utils.php` | minimal WP-CLI, which collects the messages (`\WP_CLI::get_messages( 'success' )`); `\WP_CLI::error()` ends a command with `WP_CLI_Fake_Error`. Load them only in tests in their own process, see `tests/Unit/Plugin/CliCommands.php`. |

### Synchronization

Each test of a synchronization synchronizes at least twice and changes the external source in between: one file is
deleted, one is added and one is kept. The kept file must still be the same attachment (same ID), the deleted one is
removed, the new one is imported. With subdirectories, the changed and the kept files include a file in a
subdirectory.

### Services

Services with an own API client offer a filter for a simulated client, e.g. `efml_dropbox_client` (see
`tests/Unit/Services/DropboxProtocol.php`). Requests via the HTTP API of WordPress are answered via
`replace_http_mock()` or the filter `pre_http_request`.

### Plugins of other developers

Simulate the plugin as active via the filter `option_active_plugins`, register its taxonomies or functions if needed and
then call `init()` of the integration. See `tests/Unit/ThirdParty/ActivatedIntegrations.php`.
