import { test, expect } from './fixtures';

test.describe('Add external files', () => {
    // remove all files added by these tests.
    // @ts-ignore
    test.afterEach(async ({ wp }) => {
        await wp.deleteAllAttachments();
    });

    // @ts-ignore
    test('Add an external file via dialog', async ({ page, wp }) => {
        // use the test file of this plugin, which is reachable via the Playground.
        const testFileUrl = wp.pluginFileUrl('tests/Data/example.pdf');
        const attachmentCount = await wp.getAttachmentCount();

        await page.goto(wp.adminUrl('media-new.php'));

        // open the dialog.
        await page.locator('#plupload-upload-ui').locator('a.efml-import-dialog').click();

        // wait to load.
        const urlsField = page.locator('#urls');
        await urlsField.waitFor();

        // add the URL for the test file.
        await urlsField.fill(testFileUrl);

        // set checkbox.
        await page.getByLabel('I confirm that I will respect the copyrights of these external files.').check();

        // add the file.
        await page.getByRole('button', { name: 'Add URLs' }).click();

        // wait for the message, which is shown after the import.
        await expect(page.getByText(/Import has been executed/)).toBeVisible({ timeout: 60_000 });

        // the file must be in the media library now (the message is also shown, if the import failed).
        expect(await wp.getAttachmentCount()).toBe(attachmentCount + 1);

        // and must be visible in the list view of the media library.
        await page.goto(wp.adminUrl('upload.php?mode=list'));
        await expect(page.locator('#the-list')).toContainText('example');
    });

    // @ts-ignore
    test('Missing values are shown at their fields', async ({ page, wp }) => {
        await page.goto(wp.adminUrl('media-new.php'));
        await page.locator('#plupload-upload-ui').locator('a.efml-import-dialog').click();
        const urlsField = page.locator('#urls');
        await urlsField.waitFor();
        // the buttons to open the dialog have the same class.
        const dialog = page.locator('div.efml-import-dialog');
        const errors = dialog.locator('.efml-field-error');
        const addButton = page.getByRole('button', { name: 'Add URLs' });

        // without any value both fields have a message and the first one has the focus.
        await addButton.click();
        await expect(errors).toHaveCount(2);
        await expect(urlsField).toBeFocused();
        await expect(urlsField).toHaveAttribute('aria-invalid', 'true');

        // spaces are not a URL, and the import must not start.
        await urlsField.fill('  ');
        await page.locator('#privacy_hint').check();
        await addButton.click();
        await expect(errors).toHaveCount(1);
        await expect(dialog).toBeVisible();

        // the message disappears with the input.
        await urlsField.fill('https://example.com/file.pdf');
        await expect(errors).toHaveCount(0);
    });

    // @ts-ignore
    test('The import dialog fits on small screens', async ({ page, wp }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(wp.adminUrl('media-new.php'));
        await page.locator('#plupload-upload-ui').locator('a.efml-import-dialog').click();
        await page.locator('#urls').waitFor();

        // the content must not be wider than the dialog.
        const overflow = await page.locator('.efml-import-dialog .components-modal__content').evaluate((element: HTMLElement) => element.scrollWidth - element.clientWidth);
        expect(overflow).toBeLessThanOrEqual(0);
    });

    // @ts-ignore
    test('A not reachable URL is not added', async ({ page, wp }) => {
        const attachmentCount = await wp.getAttachmentCount();

        await page.goto(wp.adminUrl('media-new.php'));
        await page.locator('#plupload-upload-ui').locator('a.efml-import-dialog').click();
        const urlsField = page.locator('#urls');
        await urlsField.waitFor();
        await urlsField.fill(wp.pluginFileUrl('tests/Data/not-existing-file.pdf'));
        await page.getByLabel('I confirm that I will respect the copyrights of these external files.').check();
        await page.getByRole('button', { name: 'Add URLs' }).click();

        // wait for the dialog after the import.
        await expect(page.getByText(/Import has been executed/)).toBeVisible({ timeout: 60_000 });

        // no file must have been added.
        expect(await wp.getAttachmentCount()).toBe(attachmentCount);
    });

    // @ts-ignore
    test('An external image is delivered by the website', async ({ page, wp }) => {
        await page.goto(wp.adminUrl('media-new.php'));
        await page.locator('#plupload-upload-ui').locator('a.efml-import-dialog').click();
        const urlsField = page.locator('#urls');
        await urlsField.waitFor();
        await urlsField.fill(wp.pluginFileUrl('tests/Data/live-example.jpg'));
        await page.getByLabel('I confirm that I will respect the copyrights of these external files.').check();
        await page.getByRole('button', { name: 'Add URLs' }).click();
        await expect(page.getByText(/Import has been executed/)).toBeVisible({ timeout: 60_000 });

        // the file is marked as external file with its source.
        const file = JSON.parse(
            await wp.php(`
                $ids = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'fields' => 'ids' ) );
                $external_file_obj = \\ExternalFilesInMediaLibrary\\ExternalFiles\\Files::get_instance()->get_file( $ids[0] );
                echo wp_json_encode( array( 'valid' => $external_file_obj->is_valid(), 'source' => $external_file_obj->get_url( true ), 'url' => wp_get_attachment_url( $ids[0] ) ) );
            `)
        );
        expect(file.valid).toBe(true);
        expect(file.source).toContain('tests/Data/live-example.jpg');

        // the used URL returns the image.
        const response = await page.request.get(file.url);
        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('image/jpeg');
    });

    // @ts-ignore
    test('The last import could be reverted', async ({ page, wp }) => {
        const originalValue = await wp.getOption('eml_revert');
        await wp.updateOption('eml_revert', 1);

        try {
            const attachmentCount = await wp.getAttachmentCount();

            // import the test file.
            await page.goto(wp.adminUrl('media-new.php'));
            await page.locator('#plupload-upload-ui').locator('a.efml-import-dialog').click();
            const urlsField = page.locator('#urls');
            await urlsField.waitFor();
            await urlsField.fill(wp.pluginFileUrl('tests/Data/example.pdf'));
            await page.getByLabel('I confirm that I will respect the copyrights of these external files.').check();
            await page.getByRole('button', { name: 'Add URLs' }).click();
            await expect(page.getByText(/Import has been executed/)).toBeVisible({ timeout: 60_000 });
            expect(await wp.getAttachmentCount()).toBe(attachmentCount + 1);

            // revert the import.
            await page.getByRole('button', { name: 'Undo this import' }).click();
            await expect(page.getByText('The last import has been reverted!')).toBeVisible();
            expect(await wp.getAttachmentCount()).toBe(attachmentCount);
        } finally {
            await wp.updateOption('eml_revert', originalValue);
        }
    });
});
