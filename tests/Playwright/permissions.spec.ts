import { test, expect } from './fixtures';

/**
 * Tests for the permissions to use external files.
 */
test.describe('Permissions', () => {
    const login = 'efml-subscriber';
    const password = 'efml-test-password';

    // @ts-ignore
    test('Users without the capability do not see the import', async ({ browser, wp }) => {
        await wp.createUser(login, password, 'subscriber');

        // login as this user in a new context (the default context is logged in as administrator).
        const context = await browser.newContext();
        const page = await context.newPage();
        // wait until the scripts of the login page are loaded, as they could reset the fields.
        await page.goto(`${wp.url}/wp-login.php`, { waitUntil: 'networkidle' });
        await page.locator('#user_login').fill(login);
        await page.locator('#user_pass').fill(password);
        await expect(page.locator('#user_pass')).toHaveValue(password);
        await page.locator('#wp-submit').click();
        await page.waitForURL(/wp-admin/);

        // the page to add external files must not be accessible.
        await page.goto(wp.adminUrl('upload.php?page=efml_local_directories'));
        await expect(page.locator('body')).toContainText('Sorry, you are not allowed to access this page.');

        // the media library must not show the button for external files.
        await page.goto(wp.adminUrl('media-new.php'));
        await expect(page.locator('a.efml-import-dialog')).toHaveCount(0);

        await context.close();
    });

    // @ts-ignore
    test('Editors could add external files, but not change the settings', async ({ browser, wp }) => {
        await wp.createUser('efml-editor', password, 'editor');
        const context = await browser.newContext();
        const page = await context.newPage();
        await page.goto(`${wp.url}/wp-login.php`, { waitUntil: 'networkidle' });
        await page.locator('#user_login').fill('efml-editor');
        await page.locator('#user_pass').fill(password);
        await expect(page.locator('#user_pass')).toHaveValue(password);
        await page.locator('#wp-submit').click();
        await page.waitForURL(/wp-admin/);

        // the dialog to add external files is available.
        await page.goto(wp.adminUrl('media-new.php'));
        await page.locator('#plupload-upload-ui').locator('a.efml-import-dialog').click();
        await expect(page.locator('#urls')).toBeVisible();

        // the settings are not.
        await page.goto(wp.adminUrl('options-general.php?page=eml_settings'));
        await expect(page.locator('body')).toContainText('Sorry, you are not allowed to access this page.');

        await context.close();
    });

    // @ts-ignore
    test('Only allowed users could load a file with limited access', async ({ page, browser, wp }) => {
        const id = await wp.importUrl(`${wp.pluginFileUrl('tests/Data/live-example.jpg')}?test=access`);
        const fileUrl = await wp.php(`echo wp_get_attachment_url( ${id} );`);
        const visitor = await browser.newContext();

        try {
            // everyone could load it.
            expect((await visitor.request.get(fileUrl)).status()).toBe(200);

            // limit the access to logged-in users.
            await page.goto(wp.adminUrl(`post.php?post=${id}&action=edit`));
            await page.getByRole('link', { name: 'Change access' }).click();
            const dialog = page.getByRole('dialog');
            await dialog.getByRole('radio', { name: 'Logged-in users' }).check();
            await dialog.getByRole('button', { name: 'Save' }).click();
            await expect(page.locator('body')).toContainText('The access has been saved');

            // visitors get the message, that it does not exist.
            expect((await visitor.request.get(fileUrl)).status()).toBe(404);
            expect((await page.request.get(fileUrl)).status()).toBe(200);
        } finally {
            await visitor.close();
            await wp.deleteAllAttachments();
        }
    });
});
