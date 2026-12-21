import { test, expect } from '@playwright/test';

for (const width of [320,375,390,768,1024,1280,1440,1920]) {
    test('Component board at '+width, async ({page}) => {
        await page.setViewportSize({width,height:1000});
        await page.goto('/preview/components');
        await page.evaluate(() => document.fonts.ready);
        await expect(page.locator('h1')).toHaveCSS('color','rgb(20, 43, 74)');
        await expect(page.locator('h1')).toHaveCSS('font-family', /Source Serif 4/);
        await expect(page.locator('.states svg')).toHaveCount(8);
        await expect(page.locator('.states').getByText('Tracker')).toHaveCount(0);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);
        if ([390,1000,1440].includes(width)) {
            await page.screenshot({path:'../qa/evidence/board-'+width+'.png',fullPage:true});
        }
        await page.getByText('View official source').click();
        await expect(page.getByRole('dialog')).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toBeHidden();
    });
}
