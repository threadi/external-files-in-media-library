// @ts-ignore
import { test as base } from '@playwright/test';
// @ts-ignore
import { execSync } from 'node:child_process';
// @ts-ignore
import { existsSync, statSync } from 'node:fs';
// @ts-ignore
import path from 'node:path';
import { getTestDatabase, loginCode, startNative, type Environment } from './native';

// @ts-ignore
const pluginRoot = path.resolve(__dirname, '../..');
const autoloadPath = path.join(pluginRoot, 'vendor', 'autoload.php');
const lockPath = path.join(pluginRoot, 'composer.lock');

/**
 * The slug of this plugin (= the directory name in the Playground).
 */
export const pluginSlug = 'external-files-in-media-library';

/**
 * The path of this plugin in the Playground.
 */
export const pluginVfsPath = `/wordpress/wp-content/plugins/${pluginSlug}`;

function needsComposerInstall(): boolean {
    if (!existsSync(autoloadPath)) return true;
    if (!existsSync(lockPath)) return false;
    return statSync(lockPath).mtimeMs > statSync(autoloadPath).mtimeMs;
}

function ensureComposerDeps(): void {
    if (!needsComposerInstall()) {
        console.log('vendor/autoload.php is up to date – do not run composer install.');
        return;
    }
    console.log('Running composer install …');
    execSync('composer install --optimize-autoloader', {
        cwd: pluginRoot,
        stdio: 'inherit',
    });
}

/**
 * Return the given string as PHP string literal.
 *
 * @param value The string.
 */
export function phpString(value: string): string {
    return "'" + value.replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";
}

/**
 * Start a new WordPress in the Playground.
 */
async function startPlayground(): Promise<Environment> {
    // load it only if it is used, as this needs some seconds.
    // @ts-ignore
    const { runCLI } = await import('@wp-playground/cli');
    const cli = await runCLI({
        command: 'server',
        workers: 6,
        mount: [
            {
                // use the absolute path, so the tests could be started from any directory.
                hostPath: pluginRoot,
                vfsPath: pluginVfsPath,
            },
        ],
        blueprint: {
            // EFML_PLAYGROUND_WP allows to use another WordPress version or a local WordPress-ZIP (e.g., without internet access).
            // @ts-ignore
            preferredVersions: { php: '8.3', wp: process.env.EFML_PLAYGROUND_WP || 'latest' },
            // do not use the automatic login: it logs in each visitor and redirects each request without cookies.
            login: false,
            steps: [
                {
                    step: 'activatePlugin',
                    pluginPath: `${pluginSlug}/${pluginSlug}.php`,
                },
            ],
        },
    });

    // the Playground redirects the very first request, even for files: do not let this happen in a test.
    await fetch(cli.serverUrl, { redirect: 'manual' });

    const run = async (code: string): Promise<string> => {
        // @ts-ignore
        const response = await cli.playground.run({ code });
        if (response.errors) {
            throw new Error(`PHP error: ${response.errors}`);
        }
        return response.text;
    };

    return {
        url: cli.serverUrl,
        root: '/wordpress',
        cookies: JSON.parse(await run(`<?php require_once '/wordpress/wp-load.php'; ${loginCode}`)),
        run,
        writeFile: async (file, content) => {
            // @ts-ignore
            await cli.playground.mkdir(path.posix.dirname(file));
            // @ts-ignore
            await cli.playground.writeFile(file, content);
        },
        close: async () => {
            await cli?.server?.close();
        },
    };
}

/**
 * Start the environment for the tests.
 *
 * The WordPress of the PHPUnit tests with the installed PHP is used, if it exists, as this is much faster. Otherwise, the
 * Playground is used. EFML_E2E forces one of them: "native" or "playground".
 */
async function startEnvironment(): Promise<Environment> {
    // @ts-ignore
    const mode = process.env.EFML_E2E || (process.env.EFML_PLAYGROUND_WP ? 'playground' : '');
    if ('playground' !== mode) {
        const database = getTestDatabase();
        if ('string' !== typeof database) {
            console.log('Using the WordPress of the PHPUnit tests.');
            return startNative(database, pluginRoot, pluginSlug);
        }
        if ('native' === mode) {
            throw new Error(`EFML_E2E=native is not possible: ${database}.`);
        }
        console.log(`Using the WordPress Playground, as ${database}.`);
    }
    return startPlayground();
}

/**
 * Helper to prepare the WordPress of the tests for single tests (options, users, files).
 *
 * Each call runs PHP directly in the environment, so no UI interaction is necessary for the preparation.
 */
export class WordPress {
    constructor(private readonly environment: Environment) {}

    /**
     * Return the URL of the WordPress.
     */
    get url(): string {
        return this.environment.url;
    }

    /**
     * Return the URL for the given path in wp-admin.
     *
     * @param adminPath The path, e.g. "options-general.php?page=eml_settings".
     */
    adminUrl(adminPath: string): string {
        return `${this.environment.url}/wp-admin/${adminPath}`;
    }

    /**
     * Return the public URL of a file of this plugin.
     *
     * @param file The path relative to the plugin directory.
     */
    pluginFileUrl(file: string): string {
        return `${this.environment.url}/wp-content/plugins/${pluginSlug}/${file}`;
    }

    /**
     * Run PHP code with loaded WordPress and return its output.
     *
     * @param code The PHP code (without "<?php").
     */
    async php(code: string): Promise<string> {
        return this.environment.run(`<?php require_once ${phpString(`${this.environment.root}/wp-load.php`)}; ${code}`);
    }

    /**
     * Save an option.
     *
     * @param name The option name.
     * @param value The value (will be saved as it would be decoded from JSON).
     */
    async updateOption(name: string, value: unknown): Promise<void> {
        await this.php(`update_option( ${phpString(name)}, json_decode( ${phpString(JSON.stringify(value))}, true ) );`);
    }

    /**
     * Delete an option.
     *
     * @param name The option name.
     */
    async deleteOption(name: string): Promise<void> {
        await this.php(`delete_option( ${phpString(name)} );`);
    }

    /**
     * Return the value of an option.
     *
     * @param name The option name.
     */
    async getOption(name: string): Promise<unknown> {
        return JSON.parse(await this.php(`echo wp_json_encode( get_option( ${phpString(name)} ) );`));
    }

    /**
     * Create a user (if it does not exist) and return its ID.
     *
     * @param login The login name.
     * @param password The password.
     * @param role The role.
     */
    async createUser(login: string, password: string, role: string): Promise<number> {
        const id = await this.php(`
            $user = get_user_by( 'login', ${phpString(login)} );
            if ( $user ) {
                wp_set_password( ${phpString(password)}, $user->ID );
                $user->set_role( ${phpString(role)} );
                echo $user->ID;
            } else {
                echo wp_insert_user( array( 'user_login' => ${phpString(login)}, 'user_pass' => ${phpString(password)}, 'user_email' => ${phpString(login + '@example.com')}, 'role' => ${phpString(role)} ) );
            }
        `);
        return parseInt(id, 10);
    }

    /**
     * Write a file in the WordPress.
     *
     * @param file The path relative to the WordPress.
     * @param content The content.
     */
    async writeFile(file: string, content: string): Promise<void> {
        await this.environment.writeFile(`${this.environment.root}/${file}`, content);
    }

    /**
     * Import a file by its URL as administrator and return its attachment ID.
     *
     * @param url The URL.
     */
    async importUrl(url: string): Promise<number> {
        const output = await this.php(`
            wp_set_current_user( 1 );
            \\ExternalFilesInMediaLibrary\\ExternalFiles\\Import::get_instance()->add_url( ${phpString(url)} );
            $external_file_obj = \\ExternalFilesInMediaLibrary\\ExternalFiles\\Files::get_instance()->get_file_by_url( ${phpString(url)} );
            echo ' ID:', $external_file_obj ? $external_file_obj->get_id() : 0;
        `);

        // the Playground sometimes shows a PHP warning before the ID.
        const id = parseInt(output.match(/ID:(\d+)$/)?.[1] ?? '0', 10);
        if (!id) {
            throw new Error(`The file ${url} could not be imported: ${output}`);
        }
        return id;
    }

    /**
     * Add an external source as administrator and return its ID.
     *
     * @param type The name of the service, e.g. "ftp".
     * @param directory The directory (URL).
     * @param fields The values of its fields.
     */
    async addSource(type: string, directory: string, fields: Record<string, string> = {}): Promise<number> {
        const values = Object.fromEntries(Object.entries(fields).map(([name, value]) => [name, { value }]));
        return parseInt(
            await this.php(`
                wp_set_current_user( 1 );
                echo \\easyDirectoryListingForWordPress\\Taxonomy::get_instance()->add( ${phpString(type)}, ${phpString(directory)}, json_decode( ${phpString(JSON.stringify(values))}, true ) );
            `),
            10
        );
    }

    /**
     * Delete an external source.
     *
     * @param id The ID.
     */
    async deleteSource(id: number): Promise<void> {
        await this.php(`wp_delete_term( ${id}, 'edlfw_archive' );`);
    }

    /**
     * Return the URLs of all external files in the media library.
     */
    async getExternalUrls(): Promise<string[]> {
        return JSON.parse(
            await this.php(`
                $urls = array();
                foreach ( \\ExternalFilesInMediaLibrary\\ExternalFiles\\Files::get_instance()->get_files() as $external_file_obj ) {
                    $urls[] = $external_file_obj->get_url( true );
                }
                echo wp_json_encode( $urls );
            `)
        );
    }

    /**
     * Return the count of attachments in the media library.
     */
    async getAttachmentCount(): Promise<number> {
        return parseInt(await this.php(`echo count( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) );`), 10);
    }

    /**
     * Delete all attachments.
     */
    async deleteAllAttachments(): Promise<void> {
        await this.php(`foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) { wp_delete_attachment( $id, true ); }`);
    }
}

export const test = base.extend<{}, { environment: Environment; wp: WordPress }>({
    // worker-scoped: runs once per test worker, not per test.
    environment: [
        // @ts-ignore
        async ({}, use) => {
            ensureComposerDeps();

            const environment = await startEnvironment();
            try {
                await use(environment);
            } finally {
                await environment.close();
            }
        },
        { scope: 'worker', timeout: 180_000 },
    ],

    // helper to prepare the WordPress for single tests.
    wp: [
        // @ts-ignore
        async ({ environment }, use) => {
            await use(new WordPress(environment));
        },
        { scope: 'worker' },
    ],

    // the default context is logged in as administrator.
    // @ts-ignore
    context: async ({ context, environment }, use) => {
        await context.addCookies(environment.cookies.map((cookie) => ({ ...cookie, url: environment.url })));
        await use(context);
    },
});

// @ts-ignore
export { expect } from '@playwright/test';
