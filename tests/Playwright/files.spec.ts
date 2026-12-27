import { test, expect } from './fixtures';

/**
 * Tests for the actions on external files in the media library.
 */
test.describe('External files in the media library', () => {
    let id = 0;
    let fileUrl = '';
    let counter = 0;

    // @ts-ignore
    test.beforeEach(async ({ wp }) => {
        // use another URL for each test: the processes of the Playground do not notice, if another one has deleted a cached
        // file and saved it again with the same name.
        fileUrl = `${wp.pluginFileUrl('tests/Data/live-example.jpg')}?test=${++counter}`;
        id = await wp.importUrl(fileUrl);
        expect(id).toBeGreaterThan(0);
    });

    // @ts-ignore
    test.afterEach(async ({ wp }) => {
        await wp.deleteAllAttachments();
    });

    // @ts-ignore
    test('The hosting of a file could be switched', async ({ page, wp }) => {
        await page.goto(wp.adminUrl(`post.php?post=${id}&action=edit`));
        const state = page.locator('.eml-hosting-state');
        await expect(state).toHaveText('File is externally hosted.');

        // save it local.
        await page.locator('.eml-change-host').click();
        await expect(page.getByRole('heading', { name: 'Hosting changed' })).toBeVisible();
        await page.reload();
        await expect(state).toHaveText('File is locally hosted.');
        expect(await wp.php(`echo wp_get_attachment_url( ${id} );`)).toContain('/wp-content/uploads/');

        // and back.
        await page.locator('.eml-change-host').click();
        await expect(page.getByRole('heading', { name: 'Hosting changed' })).toBeVisible();
        await page.reload();
        await expect(state).toHaveText('File is externally hosted.');
    });

    // @ts-ignore
    test('A file could be converted to a real file', async ({ page, wp }) => {
        await page.goto(wp.adminUrl('upload.php?mode=list'));
        const row = page.locator(`#post-${id}`);
        await row.hover();
        await row.getByRole('link', { name: 'Import as real file' }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'OK' }).click();

        // it is still in the media library, but not external anymore.
        await expect.poll(() => wp.getExternalUrls(), { timeout: 60_000 }).toEqual([]);
        expect(await wp.getAttachmentCount()).toBe(1);
        const response = await page.request.get(await wp.php(`echo wp_get_attachment_url( ${id} );`));
        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('image/jpeg');
    });

    // @ts-ignore
    test('The availability of a file could be checked', async ({ page, wp }) => {
        await page.goto(wp.adminUrl(`post.php?post=${id}&action=edit`));
        await page.locator('#eml_recheck_availability').click();
        await expect(page.getByRole('dialog')).toContainText('The file is available.');
    });

    // @ts-ignore
    test('The media library could be filtered by external files', async ({ page, wp }) => {
        // add a file, which is not external.
        const localId = await wp.php(`echo wp_insert_attachment( array( 'post_title' => 'local file', 'post_mime_type' => 'application/pdf' ), '2026/01/local.pdf' );`);

        await page.goto(wp.adminUrl('upload.php?mode=list'));
        const filter = page.locator('select').filter({ has: page.locator('option', { hasText: 'only external URLs' }) });
        await filter.selectOption({ label: 'only external URLs' });
        await page.getByRole('button', { name: 'Filter', exact: true }).click();
        await expect(page.locator(`#post-${id}`)).toBeVisible();
        await expect(page.locator(`#post-${localId}`)).toHaveCount(0);

        await filter.selectOption({ label: 'no external URLs' });
        await page.getByRole('button', { name: 'Filter', exact: true }).click();
        await expect(page.locator(`#post-${localId}`)).toBeVisible();
        await expect(page.locator(`#post-${id}`)).toHaveCount(0);
    });

    // @ts-ignore
    test('An external image is shown to visitors on the website', async ({ browser, wp }) => {
        const postUrl = await wp.php(`
            $image = '<!-- wp:image {"id":${id}} --><figure class="wp-block-image"><img src="' . wp_get_attachment_url( ${id} ) . '" alt="efml-e2e" class="wp-image-${id}"/></figure><!-- /wp:image -->';
            echo get_permalink( wp_insert_post( array( 'post_title' => 'External image', 'post_status' => 'publish', 'post_content' => $image ) ) );
        `);

        // use a new context, as it is not logged in.
        const context = await browser.newContext();
        const page = await context.newPage();
        await page.goto(postUrl);
        const image = page.getByAltText('efml-e2e');
        await expect(image).toBeVisible();
        await expect.poll(() => image.evaluate((element: HTMLImageElement) => element.naturalWidth)).toBeGreaterThan(0);
        await context.close();
    });

    // @ts-ignore
    test('Files are added in the media dialog of the editor', async ({ page, wp }) => {
        await page.goto(wp.adminUrl('post-new.php'));
        // open the dialog of WordPress to choose media files.
        await page.waitForFunction(() => 'function' === typeof (window as any).wp?.media);
        await page.evaluate(() => (window as any).wp.media({ title: 'Choose', multiple: true }).open());
        const dialog = page.locator('.media-modal:visible');
        await dialog.getByRole('tab', { name: 'Insert from URL' }).click();
        await dialog.getByRole('textbox', { name: 'URLs of the files' }).fill(wp.pluginFileUrl('tests/Data/example.pdf'));
        await dialog.getByRole('button', { name: 'Add to media library' }).click();

        // the dialog shows the library with the added file, which is already selected.
        await expect(dialog.getByRole('checkbox', { name: 'example.pdf' })).toBeChecked({ timeout: 60_000 });
        await expect(dialog.getByRole('button', { name: 'Select', exact: true })).toBeEnabled();
        expect(await wp.getExternalUrls()).toContain(wp.pluginFileUrl('tests/Data/example.pdf'));
    });
});
