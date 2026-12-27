import { test, expect } from './fixtures';

test.describe('Settings', () => {
    // @ts-ignore
    test('Loading settings page without error', async ({ page, wp }) => {
        await page.goto(wp.adminUrl('options-general.php?page=eml_settings'));
        await expect(page.getByRole('heading', { level: 1 })).toContainText('External files in Media Library');
        await expect(page.locator('body')).not.toContainText(/Fatal error|Warning:|Notice:|Deprecated:/);
    });

    // @ts-ignore
    test('Save timeout value in advanced tab', async ({ page, wp }) => {
        // remember the actual value to restore it after the test.
        const originalValue = await wp.getOption('eml_timeout');

        try {
            await page.goto(wp.adminUrl('options-general.php?page=eml_settings'));

            // switch to the tab via its link (and not a hardcoded URL), if the URL changes between versions.
            await page.getByRole('link', { name: 'Advanced' }).click();

            // the timeout is located in the sub-tab "Files" of the advanced settings.
            await page.getByRole('link', { name: 'Files', exact: true }).click();

            const timeoutInput = page.getByLabel('Max. Timeout in seconds');
            await timeoutInput.fill('45');
            await page.getByRole('button', { name: /save/i }).click();
            await expect(page.getByText('Settings saved')).toBeVisible();

            // the value must be saved: check it after reload and in the database.
            await page.reload();
            await expect(page.getByLabel('Max. Timeout in seconds')).toHaveValue('45');
            expect(String(await wp.getOption('eml_timeout'))).toBe('45');
        } finally {
            await wp.updateOption('eml_timeout', originalValue);
        }
    });

    // @ts-ignore
    test('Sections of the file types are collapsed and their state is remembered', async ({ page, wp }) => {
        const url = wp.adminUrl('options-general.php?page=eml_settings&tab=eml_file_types');
        const images = page.getByRole('button', { name: 'Images settings' });
        const audio = page.getByRole('button', { name: 'Audio settings' });

        try {
            // only the section for images is open.
            await page.goto(url);
            await expect(images).toHaveAttribute('aria-expanded', 'true');
            await expect(audio).toHaveAttribute('aria-expanded', 'false');
            await expect(page.getByLabel('Mode for Audio handling')).toBeHidden();

            // change both, wait until each state is saved.
            for (const section of [images, audio]) {
                await Promise.all([page.waitForResponse((response) => response.url().includes('users') && response.ok()), section.click()]);
            }
            await page.reload();
            await expect(images).toHaveAttribute('aria-expanded', 'false');
            await expect(audio).toHaveAttribute('aria-expanded', 'true');
            await expect(page.getByLabel('Mode for Audio handling')).toBeVisible();
        } finally {
            await wp.php(`delete_metadata( 'user', 0, 'efml_section_collapse', '', true );`);
        }
    });

    // @ts-ignore
    test('Changed file types are marked and values in collapsed sections are kept', async ({ page, wp }) => {
        const audioMode = await wp.getOption('eml_audio_mode');
        const pdfMode = await wp.getOption('eml_pdf_mode');
        await wp.updateOption('eml_pdf_mode', 'local');

        try {
            await page.goto(wp.adminUrl('options-general.php?page=eml_settings&tab=eml_file_types'));
            await expect(page.getByRole('button', { name: 'PDFs settings (customized)' })).toHaveAttribute('aria-expanded', 'true');
            await expect(page.getByRole('button', { name: 'Images settings' })).not.toContainText('customized');

            // save the page without any change.
            await page.getByRole('button', { name: /save/i }).click();
            await expect(page.getByText('Settings saved')).toBeVisible();
            expect(await wp.getOption('eml_pdf_mode')).toBe('local');
            expect(await wp.getOption('eml_audio_mode')).toBe(audioMode);
        } finally {
            await wp.updateOption('eml_pdf_mode', pdfMode);
        }
    });

    // @ts-ignore
    test('Former URLs of file types lead to their section', async ({ page, wp }) => {
        await page.goto(wp.adminUrl('options-general.php?page=eml_settings&tab=eml_file_types&subtab=pdf'));
        await expect(page).toHaveURL(/subtab=eml_file_type_settings/);
        await expect(page.getByRole('button', { name: 'PDFs settings' })).toHaveAttribute('aria-expanded', 'true');
        await expect(page.getByLabel('Mode for PDFs handling')).toBeVisible();
    });

    // @ts-ignore
    test('The search finds settings in collapsed sections and in other tabs', async ({ page, wp }) => {
        await page.goto(wp.adminUrl('options-general.php?page=eml_settings&tab=eml_file_types'));
        await page.getByRole('searchbox', { name: /search/i }).first().fill('Mode for Audio');
        await expect(page.getByLabel('Mode for Audio handling')).toBeVisible();
        await expect(page.getByLabel('Mode for Images handling')).toBeHidden();

        // settings of services, which are not part of the navigation, are found, too.
        await page.getByRole('searchbox', { name: /search/i }).first().fill('youtube');
        await expect(page.locator('.esfw-search-results')).toContainText('YouTube');
    });

    // @ts-ignore
    test('Only used services are part of the navigation', async ({ page, wp }) => {
        const url = wp.adminUrl('options-general.php?page=eml_settings&tab=services');
        const navigation = page.locator('.nav-subtab-wrapper');

        // without any external source.
        await page.goto(url);
        await expect(navigation.getByRole('link', { name: 'FTP' })).toBeHidden();
        await expect(page.getByRole('heading', { name: 'Your services' })).toHaveCount(0);
        await expect(page.locator('.tab-content').getByRole('link', { name: 'FTP', exact: true })).toBeVisible();

        // with an external source.
        const termId = parseInt(
            await wp.php(`
                wp_set_current_user( 1 );
                echo \\easyDirectoryListingForWordPress\\Taxonomy::get_instance()->add( 'ftp', 'ftp://ftp.example.com/efml-services-test/', array() );
            `),
            10
        );
        try {
            await page.goto(url);
            await expect(navigation.getByRole('link', { name: 'FTP' })).toBeVisible();
            await expect(navigation.getByRole('link', { name: 'YouTube' })).toBeHidden();
            await expect(page.getByRole('heading', { name: 'Your services' })).toBeVisible();
            await expect(page.getByRole('heading', { name: 'Further services' })).toBeVisible();

            // the settings of other services are still reachable via the overview.
            await page.locator('.tab-content').getByRole('link', { name: 'YouTube', exact: true }).click();
            await expect(navigation.getByRole('link', { name: 'YouTube' })).toBeVisible();
        } finally {
            await wp.php(`wp_delete_term( ${termId}, 'edlfw_archive' );`);
        }
    });

    // @ts-ignore
    test('The settings are also usable as DataView', async ({ page, wp }) => {
        const errors: string[] = [];
        page.on('pageerror', (error) => errors.push(error.message));
        await wp.updateOption('eml_setting_view', 'dataview');

        try {
            await page.goto(wp.adminUrl('options-general.php?page=eml_settings&tab=eml_file_types'));
            await expect(page.getByRole('heading', { name: 'Images settings' })).toBeVisible();
            await expect(page.getByRole('button', { name: 'Audio settings' })).toHaveAttribute('aria-expanded', 'false');
            await page.getByRole('button', { name: 'Audio settings' }).click();
            await expect(page.getByLabel('Mode for Audio handling')).toBeVisible();
            expect(errors).toEqual([]);
        } finally {
            await wp.updateOption('eml_setting_view', 'classic');
            await wp.php(`delete_metadata( 'user', 0, 'efml_section_collapse', '', true );`);
        }
    });
});
