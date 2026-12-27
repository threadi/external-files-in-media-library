import { test, expect, phpString } from './fixtures';

/**
 * Tests for the configuration of the synchronization of an external source.
 */
test.describe('Synchronization', () => {
    let termId = 0;
    // an FTP directory is used, as its configuration dialog does not need a connection.
    const directory = 'ftp://ftp.example.com/efml-sync-test/';

    /**
     * Open the configuration of the synchronization for the external source of this test.
     *
     * Since WordPress 7.0 the external sources are shown as DataView, in which the state opens the configuration. Older
     * versions show a table with a button.
     *
     * @param page The page with the list of external sources.
     */
    // @ts-ignore
    async function openConfiguration(page): Promise<void> {
        const row = page.getByRole('row').filter({ hasText: directory });
        await row
            .getByRole('button', { name: /^Synchronization:/ })
            .or(row.locator(`span.efml-sync[data-term-id="${termId}"]`))
            .first()
            .click();
    }

    // @ts-ignore
    test.beforeAll(async ({ wp }) => {
        // enable the synchronization with the extension for file sizes.
        await wp.php(`
            update_option( 'eml_sync', 1 );
            update_option( 'eml_sync_extensions', array_values( array_unique( array_merge( \\ExternalFilesInMediaLibrary\\ExternalFiles\\SynchronizationDialog::get_instance()->get_default_extensions(), array( 'sync_by_size' ) ) ) ) );
        `);

        // create the external source.
        termId = parseInt(
            await wp.php(`
                wp_set_current_user( 1 );
                echo \\easyDirectoryListingForWordPress\\Taxonomy::get_instance()->add( 'ftp', ${phpString(directory)}, array( 'login' => array( 'value' => 'login' ), 'password' => array( 'value' => 'password' ) ) );
            `),
            10
        );
        expect(termId).toBeGreaterThan(0);
    });

    // @ts-ignore
    test.afterAll(async ({ wp }) => {
        await wp.php(`wp_delete_term( ${termId}, 'edlfw_archive' ); update_option( 'eml_sync', 0 );`);
    });

    // @ts-ignore
    test('File sizes in the configuration of a synchronization are saved', async ({ page, wp }) => {
        await page.goto(wp.adminUrl('edit-tags.php?taxonomy=edlfw_archive&post_type=attachment'));

        // open the configuration dialog.
        await openConfiguration(page);
        const dialog = page.locator('.efml-sync-config');
        await expect(dialog).toBeVisible();

        // set the file sizes.
        await dialog.locator('#min_size').fill('100');
        await dialog.locator('#max_size').fill('5000');

        // confirm the copyrights (required field).
        await dialog.getByLabel('I confirm that I will respect the copyrights of these external files.').check();

        // save the configuration.
        await page.getByRole('button', { name: 'Save' }).click();
        await expect(page.getByText('The new configuration for this synchronization has been saved.')).toBeVisible();

        // the values must be saved on the external source.
        const sizes = JSON.parse(
            await wp.php(`echo wp_json_encode( array( get_term_meta( ${termId}, 'eml_sync_min_size', true ), get_term_meta( ${termId}, 'eml_sync_max_size', true ) ) );`)
        );
        expect(sizes.map(Number)).toEqual([100, 5000]);

        // and must be shown in the dialog again.
        await page.goto(wp.adminUrl('edit-tags.php?taxonomy=edlfw_archive&post_type=attachment'));
        await openConfiguration(page);
        await expect(page.locator('.efml-sync-config #min_size')).toHaveValue('100');
        await expect(page.locator('.efml-sync-config #max_size')).toHaveValue('5000');
    });

    // @ts-ignore
    test('New files are imported and removed files are deleted', async ({ page, wp }) => {
        // use a list of files on this website as external source.
        const list = 'wp-content/uploads/efml-e2e-list.csv';
        const listUrl = `${wp.url}/${list}`;
        const pdf = wp.pluginFileUrl('tests/Data/example.pdf');
        const image = wp.pluginFileUrl('tests/Data/live-example.jpg');
        await wp.writeFile(list, `File\n${pdf}\n${image}\n`);
        const sourceId = await wp.addSource('csv', listUrl, { list_type: 'csv', list_file: '', list_url: listUrl, login: '', password: '' });

        /** Run the synchronization via the list of external sources. */
        const synchronize = async (result = 'Synchronization has been executed'): Promise<void> => {
            await page.goto(wp.adminUrl('edit-tags.php?taxonomy=edlfw_archive&post_type=attachment'));
            const row = page.getByRole('row').filter({ hasText: listUrl });
            await row.getByRole('button', { name: 'Synchronize', exact: true }).or(row.getByText('Now', { exact: true })).first().click();
            await page.getByRole('button', { name: 'Yes, synchronize now' }).click();
            await expect(page.getByRole('heading', { name: result })).toBeVisible({ timeout: 60_000 });
        };

        try {
            const count = await wp.getAttachmentCount();
            await synchronize();
            expect(await wp.getExternalUrls()).toEqual(expect.arrayContaining([pdf, image]));
            expect(await wp.getAttachmentCount()).toBeGreaterThanOrEqual(count + 2);

            // remove one file from the list: only this one is deleted.
            await wp.writeFile(list, `File\n${pdf}\n`);
            await synchronize();
            const urls = await wp.getExternalUrls();
            expect(urls).toContain(pdf);
            expect(urls).not.toContain(image);

            // the list is not available anymore: the dialog tells it and the file is kept.
            await wp.php(`unlink( ABSPATH . '${list}' );`);
            await synchronize('Synchronization failed');
            await expect(page.getByRole('button', { name: 'Open log' })).toBeVisible();
            expect(await wp.getExternalUrls()).toContain(pdf);
        } finally {
            await wp.deleteSource(sourceId);
            await wp.deleteAllAttachments();
        }
    });
});
