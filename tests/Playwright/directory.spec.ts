import { test, expect } from './fixtures';

/**
 * Tests for the directory listing, with a local directory as it is available in each environment.
 */
test.describe('Directory listing', () => {
    let termId = 0;
    let directory = '';

    // @ts-ignore
    test.beforeAll(async ({ wp }) => {
        // create a directory with a subdirectory.
        directory = await wp.php(`
            $directory = WP_CONTENT_DIR . '/uploads/efml-e2e-source/';
            wp_mkdir_p( $directory . 'sub' );
            copy( WP_PLUGIN_DIR . '/external-files-in-media-library/tests/Data/example.pdf', $directory . 'example.pdf' );
            copy( WP_PLUGIN_DIR . '/external-files-in-media-library/tests/Data/live-example.jpg', $directory . 'image.jpg' );
            copy( WP_PLUGIN_DIR . '/external-files-in-media-library/tests/Data/example.pdf', $directory . 'sub/other.pdf' );
            echo 'file://' . $directory;
        `);
        termId = await wp.addSource('local', directory);
    });

    // @ts-ignore
    test.afterAll(async ({ wp }) => {
        await wp.deleteSource(termId);
    });

    // @ts-ignore
    test.beforeEach(async ({ page, wp }) => {
        await page.goto(wp.adminUrl(`upload.php?page=efml_local_directories&method=local&term=${termId}`));
        await expect(page.getByRole('row').filter({ hasText: 'example.pdf' })).toBeVisible();
    });

    // @ts-ignore
    test.afterEach(async ({ wp }) => {
        await wp.deleteAllAttachments();
    });

    // @ts-ignore
    test('A single file could be imported', async ({ page, wp }) => {
        await page.getByRole('row').filter({ hasText: 'example.pdf' }).getByRole('button', { name: 'Import' }).click();
        await page.getByLabel('I confirm that I will respect the copyrights of these external files.').check();
        await page.getByRole('button', { name: 'Add URL', exact: true }).click();
        await expect(page.getByText(/Import has been executed/)).toBeVisible({ timeout: 60_000 });
        expect(await wp.getExternalUrls()).toEqual([`${directory}example.pdf`]);
    });

    // @ts-ignore
    test('All files of a directory could be imported', async ({ page, wp }) => {
        await page.getByRole('button', { name: 'Import this directory now' }).click();
        await page.getByLabel('I confirm that I will respect the copyrights of these external files.').check();
        await page.getByRole('button', { name: 'Add URLs' }).click();
        await expect(page.getByText(/Import has been executed/)).toBeVisible({ timeout: 60_000 });
        
        // the files of its subdirectories are not imported by default.
        expect((await wp.getExternalUrls()).sort()).toEqual([`${directory}example.pdf`, `${directory}image.jpg`]);
    });

    // @ts-ignore
    test('The connection could be tested', async ({ page, wp }) => {
        await page.getByRole('button', { name: 'Run connection test' }).click();
        const dialog = page.getByRole('dialog', { name: 'Connection test successful' });
        await expect(dialog).toBeVisible({ timeout: 60_000 });
        await expect(dialog).toContainText('The directory could be read');

        // the test file must not remain.
        expect(await wp.php(`echo implode( ',', array_diff( scandir( WP_CONTENT_DIR . '/uploads/efml-e2e-source' ), array( '.', '..' ) ) );`)).toBe('example.pdf,image.jpg,sub');
    });

    // @ts-ignore
    test('Files are imported in the background via the queue', async ({ page, wp }) => {
        await page.getByRole('row').filter({ hasText: 'example.pdf' }).getByRole('button', { name: 'Import' }).click();
        await page.getByLabel('Add this URL to the queue').check();
        await page.getByLabel('I confirm that I will respect the copyrights of these external files.').check();
        await page.getByRole('button', { name: 'Add URL', exact: true }).click();
        await expect(page.getByRole('dialog')).toContainText(/queue/i, { timeout: 60_000 });

        // process the queue via its page.
        await page.goto(wp.adminUrl('options-general.php?page=eml_settings&tab=eml_status&subtab=eml_queue_table'));
        await expect(page.getByRole('cell', { name: `${directory}example.pdf` })).toBeVisible();
        await page.getByRole('link', { name: 'Process queue' }).click();
        await page.getByRole('dialog').locator('button.is-primary').click();
        await expect.poll(() => wp.getExternalUrls(), { timeout: 60_000 }).toEqual([`${directory}example.pdf`]);
    });
});

/**
 * Tests for external files, which are used in contents.
 */
test.describe('Files in contents', () => {
    // @ts-ignore
    test('Files of other servers in contents are found', async ({ page, wp }) => {
        const postId = await wp.php(`
            echo wp_insert_post( array( 'post_title' => 'Content with image', 'post_status' => 'publish', 'post_content' => '<!-- wp:image --><figure class="wp-block-image"><img src="https://files.example.com/efml-e2e.jpg" alt=""/></figure><!-- /wp:image -->' ) );
        `);
        try {
            await page.goto(wp.adminUrl('upload.php?page=efml_local_directories&efml_content_files=1'));
            await page.getByRole('button', { name: /^Search (in contents|again)$/ }).click();
            // the search runs in the background.
            const row = page.getByRole('row').filter({ hasText: 'efml-e2e.jpg' });
            await expect(row).toBeVisible({ timeout: 60_000 });
            await expect(row).toContainText('On another server');
            await expect(row.getByRole('link', { name: 'Content with image' })).toBeVisible();
        } finally {
            await wp.php(`wp_delete_post( ${postId}, true );`);
        }
    });
});
