// @ts-ignore
import { execFile, execFileSync, spawn } from 'node:child_process';
// @ts-ignore
import { cpSync, existsSync, mkdirSync, mkdtempSync, rmSync, symlinkSync, unlinkSync, writeFileSync } from 'node:fs';
// @ts-ignore
import { createServer } from 'node:net';
// @ts-ignore
import os from 'node:os';
// @ts-ignore
import path from 'node:path';

/**
 * The environment, in which the tests are running.
 */
export interface Environment {
    /** The URL of the WordPress. */
    url: string;

    /** The absolute path of the WordPress in the environment. */
    root: string;

    /** The cookies to log in the administrator. */
    cookies: { name: string; value: string }[];

    /** Run PHP code (with "<?php") and return its output. */
    run(code: string): Promise<string>;

    /** Write a file. */
    writeFile(file: string, content: string): Promise<void>;

    /** Stop the environment and remove its data. */
    close(): Promise<void>;
}

/**
 * The prefix of the tables. PHPUnit uses "wptests_" in the same database.
 */
const tablePrefix = 'wpe2e_';

// the same directories as in bin/install-wp-tests.sh.
// @ts-ignore
const tmpDir = (process.env.TMPDIR || '/tmp').replace(/\/$/, '');
// @ts-ignore
const coreDir = process.env.WP_CORE_DIR || path.join(tmpDir, 'wordpress');
// @ts-ignore
const testsConfig = path.join(process.env.WP_TESTS_DIR || path.join(tmpDir, 'wordpress-tests-lib'), 'wp-tests-config.php');
// @ts-ignore
const phpBinary = process.env.EFML_E2E_PHP || 'php';
// the settings for PHP: Xdebug would slow down the tests, OPcache speeds them up.
const phpArguments = ['-d', 'display_errors=stderr', '-d', 'opcache.enable=1', '-d', 'opcache.enable_cli=1', '-d', 'memory_limit=512M'];
// @ts-ignore
const phpEnvironment = { ...process.env, XDEBUG_MODE: 'off', PHP_CLI_SERVER_WORKERS: '4' };

/**
 * PHP code, which returns the cookies to log in the administrator as JSON.
 */
export const loginCode = `
    $expiration = time() + DAY_IN_SECONDS;
    $token = WP_Session_Tokens::get_instance( 1 )->create( $expiration );
    echo wp_json_encode( array(
        array( 'name' => AUTH_COOKIE, 'value' => wp_generate_auth_cookie( 1, $expiration, 'auth', $token ) ),
        array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( 1, $expiration, 'logged_in', $token ) ),
    ) );
`;

type Database = { name: string; user: string; password: string; host: string };

/**
 * Return the access to the database of the PHPUnit tests or the reason, why it could not be used.
 */
export function getTestDatabase(): Database | string {
    if (!existsSync(path.join(coreDir, 'wp-settings.php')) || !existsSync(testsConfig)) {
        return 'the WordPress for the PHPUnit tests is not installed (composer test-install)';
    }
    try {
        const code = `
            require getenv( 'EFML_E2E_CONFIG' );
            mysqli_report( MYSQLI_REPORT_OFF );
            $host = explode( ':', DB_HOST, 2 );
            $port = isset( $host[1] ) && ctype_digit( $host[1] ) ? (int) $host[1] : 0;
            $socket = isset( $host[1] ) && ! ctype_digit( $host[1] ) ? $host[1] : '';
            if ( ! @mysqli_connect( $host[0], DB_USER, DB_PASSWORD, DB_NAME, $port, $socket ) ) {
                exit( 1 );
            }
            echo json_encode( array( 'name' => DB_NAME, 'user' => DB_USER, 'password' => DB_PASSWORD, 'host' => DB_HOST ) );
        `;
        return JSON.parse(
            execFileSync(phpBinary, ['-r', code], { env: { ...phpEnvironment, EFML_E2E_CONFIG: testsConfig }, stdio: ['ignore', 'pipe', 'ignore'], encoding: 'utf8' })
        );
    } catch {
        return 'PHP or the database of the PHPUnit tests is not usable';
    }
}

/**
 * Return a string as PHP string literal.
 *
 * @param value The string.
 */
function quote(value: string): string {
    return "'" + value.replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";
}

/**
 * Return a free port.
 */
async function getFreePort(): Promise<number> {
    return new Promise((resolve, reject) => {
        const server = createServer();
        server.on('error', reject);
        server.listen(0, '127.0.0.1', () => {
            const port = server.address().port;
            server.close(() => resolve(port));
        });
    });
}

/**
 * Start a new WordPress with the installed PHP.
 *
 * It uses a copy of the WordPress for the PHPUnit tests and its database, but own tables and an own wp-content directory.
 * Both are created for each start, so the tests have a fresh WordPress like in the Playground.
 *
 * @param database The access to the database.
 * @param pluginRoot The path of this plugin.
 * @param pluginSlug The slug of this plugin.
 */
export async function startNative(database: Database, pluginRoot: string, pluginSlug: string): Promise<Environment> {
    const root = mkdtempSync(path.join(os.tmpdir(), 'efml-e2e-'));
    const pluginLink = path.join(root, 'wp-content', 'plugins', pluginSlug);
    const port = await getFreePort();
    const url = `http://127.0.0.1:${port}`;
    let server: ReturnType<typeof spawn> | undefined;

    const run = (code: string): Promise<string> =>
        new Promise((resolve, reject) => {
            const child = execFile(phpBinary, phpArguments, { env: phpEnvironment, maxBuffer: 50 * 1024 * 1024 }, (error: Error | null, stdout: string, stderr: string) => {
                if (error) {
                    reject(new Error(`PHP error: ${stderr || stdout || error.message}`));
                    return;
                }
                resolve(stdout);
            });
            // the code is sent via stdin.
            child.stdin.end(code);
        });

    // remove the tables of the tests.
    const dropTables = `
        foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( ${quote(tablePrefix)} ) . '%' ) ) as $table ) {
            $wpdb->query( 'DROP TABLE \`' . $table . '\`' );
        }
    `;

    const close = async (): Promise<void> => {
        if (server && null === server.exitCode) {
            const exited = new Promise((resolve) => server.once('exit', resolve));
            // stop also the workers of the server.
            try {
                process.kill(-server.pid, 'SIGTERM');
            } catch {
                server.kill();
            }
            await exited;
        }
        try {
            await run(`<?php define( 'WP_INSTALLING', true ); define( 'SHORTINIT', true ); require ${quote(path.join(root, 'wp-load.php'))}; ${dropTables}`);
        } finally {
            // remove the link first, so the plugin itself is never touched.
            if (existsSync(pluginLink)) {
                unlinkSync(pluginLink);
            }
            rmSync(root, { recursive: true, force: true, maxRetries: 3 });
        }
    };

    // copy the WordPress without its content.
    const ignored = [path.join(coreDir, 'wp-content'), path.join(coreDir, 'wp-config.php')];
    cpSync(coreDir, root, { recursive: true, filter: (source: string) => !ignored.includes(source) });
    mkdirSync(path.join(root, 'wp-content', 'plugins'), { recursive: true });
    mkdirSync(path.join(root, 'wp-content', 'mu-plugins'));
    mkdirSync(path.join(root, 'wp-content', 'uploads'));
    cpSync(path.join(coreDir, 'wp-content', 'themes'), path.join(root, 'wp-content', 'themes'), { recursive: true });
    symlinkSync(pluginRoot, pluginLink, 'junction');

    // do not send any email.
    writeFileSync(path.join(root, 'wp-content', 'mu-plugins', 'efml-e2e.php'), "<?php add_filter( 'pre_wp_mail', '__return_true' );");

    // forward requests for not existing files to WordPress.
    writeFileSync(
        path.join(root, 'efml-e2e-router.php'),
        `<?php
        $path = __DIR__ . rawurldecode( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
        if ( is_file( $path ) || is_file( rtrim( $path, '/' ) . '/index.php' ) ) {
            return false;
        }
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['PHP_SELF']    = '/index.php';
        require __DIR__ . '/index.php';`
    );

    writeFileSync(
        path.join(root, 'wp-config.php'),
        `<?php
        define( 'DB_NAME', ${quote(database.name)} );
        define( 'DB_USER', ${quote(database.user)} );
        define( 'DB_PASSWORD', ${quote(database.password)} );
        define( 'DB_HOST', ${quote(database.host)} );
        define( 'DB_CHARSET', 'utf8mb4' );
        define( 'DB_COLLATE', '' );
        $table_prefix = ${quote(tablePrefix)};
        foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $key ) {
            define( $key, md5( $key . __DIR__ ) );
        }
        define( 'WP_DEBUG', false );
        define( 'WP_ENVIRONMENT_TYPE', 'local' );
        if ( ! defined( 'ABSPATH' ) ) {
            define( 'ABSPATH', __DIR__ . '/' );
        }
        require_once ABSPATH . 'wp-settings.php';`,
        { mode: 0o600 }
    );

    const prepare = `<?php
        $_SERVER['HTTP_HOST']   = '127.0.0.1:${port}';
        $_SERVER['REQUEST_URI'] = '/';
    `;
    const load = `require_once ${quote(path.join(root, 'wp-load.php'))};`;

    try {
        // remove tables of a cancelled run and install WordPress.
        await run(`${prepare}
            define( 'WP_INSTALLING', true );
            define( 'WP_SITEURL', ${quote(url)} );
            ${load}
            ${dropTables}
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            wp_install( 'My WordPress Website', 'admin', 'admin@example.com', true, '', 'password' );
            update_option( 'permalink_structure', '/%postname%/' );
        `);

        // activate the plugin.
        await run(`${prepare} ${load}
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
            wp_set_current_user( 1 );
            $result = activate_plugin( ${quote(`${pluginSlug}/${pluginSlug}.php`)} );
            if ( is_wp_error( $result ) ) {
                fwrite( STDERR, $result->get_error_message() );
                exit( 1 );
            }
            flush_rewrite_rules();
        `);

        // start the web server.
        server = spawn(phpBinary, [...phpArguments, '-S', `127.0.0.1:${port}`, '-t', root, path.join(root, 'efml-e2e-router.php')], {
            env: phpEnvironment,
            stdio: 'ignore',
            detached: true,
        });
        for (let i = 0; ; i++) {
            try {
                await fetch(`${url}/wp-includes/images/blank.gif`);
                break;
            } catch (error) {
                if (i >= 50 || null !== server.exitCode) {
                    throw error;
                }
                await new Promise((resolve) => setTimeout(resolve, 100));
            }
        }

        // create the cookies for the administrator.
        const cookies = JSON.parse(await run(`${prepare} ${load} ${loginCode}`));

        return {
            url,
            root,
            cookies,
            run: (code) => run(code.replace('<?php', prepare)),
            writeFile: async (file, content) => {
                mkdirSync(path.dirname(file), { recursive: true });
                writeFileSync(file, content);
            },
            close,
        };
    } catch (error) {
        await close().catch(() => {});
        throw error;
    }
}
