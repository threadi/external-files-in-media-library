import { test, expect } from './fixtures';

/**
 * Tests for the message, which is shown after the installation.
 */
test.describe('Message after the installation', () => {
    // the dashboard also shows a widget of this plugin with a link to the quickstart.
    const message = '.etfw-transient';

    // show the message as after an activation without any user (e.g. via WP CLI).
    // @ts-ignore
    test.beforeEach(async ({ wp }) => {
        await wp.php(`
            wp_set_current_user( 0 );
            $transients_obj = \\ExternalFilesInMediaLibrary\\Dependencies\\easyTransientsForWordPress\\Transients::get_instance();
            $transients_obj->get_transient_by_name( 'eml_welcome' )->delete_dismiss();
            $transient_obj = $transients_obj->add();
            $transient_obj->set_dismissible_days( 2 );
            $transient_obj->set_name( 'eml_welcome' );
            $transient_obj->set_message( \\ExternalFilesInMediaLibrary\\Plugin\\Install::get_instance()->get_welcome_message() );
            $transient_obj->set_type( 'success' );
            $transient_obj->save();
        `);
    });

    // @ts-ignore
    test('It leads to the dialog for URLs', async ({ page, wp }) => {
        await page.goto(wp.adminUrl('index.php'));
        await page.locator(message).getByRole('link', { name: 'Add your first file by its URL' }).click();
        await page.waitForURL(/media-new\.php/);
        await expect(page.locator('#urls')).toBeVisible();

        // the message is not shown anymore.
        await page.goto(wp.adminUrl('index.php'));
        await expect(page.locator(message).getByRole('link', { name: 'Open quickstart' })).toHaveCount(0);
    });

    // @ts-ignore
    test('It leads to the quickstart', async ({ page, wp }) => {
        await page.goto(wp.adminUrl('index.php'));
        await page.locator(message).getByRole('link', { name: 'Open quickstart' }).click();
        await page.waitForURL(/efml_setup=1/);
        await expect(page.getByText('What would you like to do?')).toBeVisible();
    });

    // @ts-ignore
    test('It starts the intro', async ({ page, wp }) => {
        await page.goto(wp.adminUrl('index.php'));
        await page.locator(message).getByText('Show me how it works').click();
        const intro = page.locator('.driver-popover');
        await expect(intro).toBeVisible();

        // the message is removed, the intro goes on.
        await expect(page.locator(message)).toHaveCount(0);
        const title = await intro.locator('.driver-popover-title').innerText();
        await intro.locator('.driver-popover-next-btn').click();
        await expect(intro.locator('.driver-popover-title')).not.toHaveText(title);
    });

    // @ts-ignore
    test('It could be hidden', async ({ page, wp }) => {
        await page.goto(wp.adminUrl('index.php'));
        await page.locator(message).getByRole('link', { name: 'Hide this message' }).click();
        await page.waitForURL(/upload\.php/);
        await expect(page.locator(message).getByRole('link', { name: 'Hide this message' })).toHaveCount(0);
    });
});
