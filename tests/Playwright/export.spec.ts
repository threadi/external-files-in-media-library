import { test, expect, phpString } from './fixtures';
// @ts-ignore
import path from 'node:path';

/**
 * Tests for the export of media files to an external source.
 */
test.describe('Export', () => {
    // @ts-ignore
    test.afterAll(async ({ wp }) => {
        await wp.deleteAllAttachments();
        await wp.updateOption('eml_export', 0);
    });

    // @ts-ignore
    test('An uploaded file is moved to the external source', async ({ page, wp }) => {
        // use a local directory as external source, as it is available in each environment.
        await wp.updateOption('eml_export', 1);
        const directory = await wp.php(`
            $directory = WP_CONTENT_DIR . '/uploads/efml-e2e-export/';
            wp_mkdir_p( $directory );
            echo $directory;
        `);
        const sourceId = await wp.addSource('local', `file://${directory}`);

        try {
            // enable the export for this external source.
            await page.goto(wp.adminUrl('edit-tags.php?taxonomy=edlfw_archive&post_type=attachment'));
            await page
                .getByRole('button', { name: /^Export: Off/ })
                .or(page.locator(`.efml-export[data-term-id="${sourceId}"]`))
                .first()
                .click();
            const dialog = page.getByRole('dialog');
            await dialog.getByLabel('Enable:').check();
            await dialog.getByLabel('Main export:').check();
            await dialog.getByLabel('URL:').fill(`${wp.url}/wp-content/uploads/efml-e2e-export/`);
            await dialog.getByRole('button', { name: 'Save' }).click();
            await expect(dialog).toContainText('The configuration has been saved successfully.');

            // upload a file with the simple form of WordPress.
            await page.goto(wp.adminUrl('media-new.php?browser-uploader'));
            // @ts-ignore
            await page.locator('#async-upload').setInputFiles(path.resolve(__dirname, '../Data/live-example.jpg'));
            await page.locator('#html-upload').click();
            await page.waitForURL(/upload\.php/);

            // it is saved in the external source and marked as external file.
            expect(await wp.php(`echo file_exists( ${phpString(directory)} . 'live-example.jpg' ) ? 'yes' : 'no';`)).toBe('yes');
            expect(await wp.getExternalUrls()).toHaveLength(1);

            // and it is still delivered by the website.
            const url = await wp.php(`echo wp_get_attachment_url( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'fields' => 'ids' ) )[0] );`);
            const response = await page.request.get(url);
            expect(response.status()).toBe(200);
            expect(response.headers()['content-type']).toContain('image/jpeg');
        } finally {
            await wp.deleteAllAttachments();
            await wp.deleteSource(sourceId);
        }
    });
});
