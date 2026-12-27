import { test, expect } from './fixtures';

/**
 * Tests for the quickstart.
 */
test.describe('Quickstart', () => {
    // @ts-ignore
    test('The goals are shown and the first one leads to the dialog for URLs', async ({ page, wp }) => {
        await page.goto(wp.adminUrl('upload.php?page=efml_local_directories&efml_setup=1'));

        // the most used goals are available.
        for (const goal of ['Add single files by their URL', 'Embed and synchronize external files', 'Import local files', 'Offload your media library']) {
            await expect(page.getByText(goal, { exact: true })).toBeVisible();
        }

        // choose the goal without any configuration.
        await page.getByText('Add single files by their URL', { exact: true }).click();
        await page.getByRole('button', { name: 'Continue' }).click();
        await expect(page.getByText('You do not have to configure anything.')).toBeVisible();
        await page.getByRole('button', { name: 'Continue' }).click();

        // finish it: the dialog is opened directly.
        await page.getByRole('button', { name: 'Completed' }).click();
        await page.waitForURL(/media-new\.php/);
        await expect(page.locator('#urls')).toBeVisible();

        // the dialog is not opened again after a reload.
        await expect(page).not.toHaveURL(/efml_add_urls/);
        await page.reload();
        await expect(page.locator('#plupload-upload-ui').locator('a.efml-import-dialog')).toBeVisible();
        await expect(page.locator('#urls')).toHaveCount(0);
    });
});
