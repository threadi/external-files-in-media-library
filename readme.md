# External files in media library

## About

This repository provides the features of the WordPress plugin _External files in media library_. The repository is used as a basis for deploying the plugin to the WordPress repository. It is not intended to run as a plugin as it is, even if that is possible for development.

## Hint

As user of the plugin you find documentation for protocols and handling in the [doc-directory](https://github.com/threadi/external-files-in-media-library/tree/master/docs/).

## Usage

After checkout go through the following steps:

### By hand

Run the following commands in this order:

1. `composer install`
2. `npm i`
3. `npm run build`
4. after that the plugin can be activated in WordPress.

### Using ant

1. copy _build/build.properties.dist_ to _build/build.properties_.
2. modify the _build/build.properties_ file - note the comments in the file.
3. after that the plugin can be activated in WordPress.

### Using Taskfile

1. Run this command: `task prepare`
2. after that the plugin can be activated in WordPress.

## Release

### From local environment by hand

1. `composer install`
2. `npm i`
3. `npm run build`
4. `composer test-install`
5. `composer test`
6. `vendor/bin/phpstan analyse`
7. `vendor/bin/phpcbf .`
8. `vendor/bin/phpcs .`
9. Set version nummer in _readme.txt_ and _external-files-in-media-library.php_.
10. Create the release ZIP with all necessary folders and files.

### From local environment with ant

1. increase the version number in _build/build.properties_.
2. execute the following command in _build/_: `ant build`
3. after that you will find a zip file in the release directory, which could be used in WordPress to install it.

### From local environment with Taskfile

1. execute the following command in the main directory: `task release -- 5.0.0` - adjust the version number.
2. after that you will find a zip file in the release directory, which could be used in WordPress to install it.

### On GitHub

1. Create a new tag with the new version number.
2. The release zip will be created by a GitHub action.

## Translations

I recommend translating this plugin in the [WordPress Translating tool](https://translate.wordpress.org/projects/wp-plugins/external-files-in-media-library/).

For manual translation I recommend to use [PoEdit](https://poedit.net/) to translate texts for this plugin.

## Check for WordPress Coding Standards

### Initialize

`composer install`

### Run

`vendor/bin/phpcs .`

### Repair

`vendor/bin/phpcbf .`

## Generate documentation

`vendor/bin/wp-documentor parse app --format=markdown --output=docs/hooks.md --prefix=efml_ --exclude=Dependencies`

## Check for WordPress VIP Coding Standards

Hint: this check runs against the VIP-GO-platform, not our target for this plugin. Many warnings can be ignored.

### Run

`vendor/bin/phpcs --extensions=php --ignore=*/attributes/*,*/blocks/*,*/example/*,*/css/*,*/vendor/*,*/node_modules/*,*/svn/*,*/tests/* --standard=WordPress-VIP-Go .`

## Check PHP compatibility

`vendor/bin/phpcs -p app --standard=PHPCompatibilityWP`

## Analyze with PHPStan

`vendor/bin/phpstan analyse`

## Check with the plugin "Plugin Check"

`wp plugin check --error-severity=7 --warning-severity=6 --include-low-severity-errors --categories=plugin_repo --format=json --slug=external-files-in-media-library .`

## PHP Unit tests

### Initialize the test environment

`composer test-install`

### Run them

`composer test`

`composer test-parallel` runs the same tests in two parts at the same time, which is much faster. It is also used by
`ant build`. Each part has its own WordPress files and test servers and its own database in a temporary MariaDB server, so
the program `mariadbd` must be installed (otherwise the tests run one after the other).

### Code coverage

`composer test-coverage`

Needs the PHP extension pcov, e.g. on Debian: `apt install php-pcov`

`composer test-coverage-full` merges the coverage of the tests of a single website and of the tests for multisites
(report in `coverage/`). See [Unit tests](docs/tests.md) for the helpers for new tests.

### Tests for multisite

`composer test-multisite`

Runs the tests for multisites in a multisite installation. They are skipped in `composer test`.

### Tests with FTP, FTPS, SFTP and HTTP servers

Some tests use real FTP, FTPS, SFTP and HTTP servers on 127.0.0.1. The HTTP server also simulates the WordPress REST API.
Without them, these tests are skipped.

1. Install the Python modules once, e.g. on Debian: `apt install python3-pyftpdlib python3-openssl python3-paramiko` (the HTTP server needs only Python itself)
2. For the SFTP tests, the PHP extension ssh2 is necessary, e.g. on Debian: `apt install php-ssh2`
3. `bin/test-servers.sh start`
4. `composer test`
5. `bin/test-servers.sh stop`

The servers run as the actual user on the ports 2121, 2122, 2990, 2991, 2222, 8181 and 30000-30099, never as root.
See bin/test-servers.sh to change them. `ant build` starts and stops the servers itself.
Restart the servers after changes on their scripts in tests/Servers, otherwise the tests fail with a hint.
Use `composer test -- -v` to see why tests were skipped.

## Playwright

See: https://wordpress.github.io/wordpress-playground/guides/e2e-testing-with-playwright/

### Prepare

```
npm install
npx playwright install chromium
```

### Run

`npx playwright test`

The tests use one of these environments, both with a new WordPress for each run:

* `native`: the WordPress and the database of the PHPUnit tests (`composer test-install`) with your installed PHP. This is
  much faster and is used, if it is available. The tests work on a copy of the files in the temporary directory and with
  their own tables (prefix `wpe2e_`), both are removed afterward. Do not start two runs at the same time.
* `playground`: the WordPress Playground. It is used if the first one is not available, e.g. in GitHub Actions.

Settings via environment variables:

* `EFML_E2E`: `native` or `playground` to force one of them
* `EFML_E2E_PHP`: path of the PHP binary for `native`, default `php`
* `EFML_PLAYGROUND_WP`: WordPress version or path of a WordPress ZIP for `playground`

Run only some tests: `npx playwright test settings`
