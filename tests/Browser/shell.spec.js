import { test, expect } from '@playwright/test';

for (const width of [320,375,390,768,1024,1280,1440,1920]) {
    test('Student and admin shells at '+width, async ({page}) => {
        await page.setViewportSize({width,height:844});
        for (const [layout,item] of [['student','Explore'],['admin','Verification queue']]) {
            await page.goto('/preview/'+layout);
            await expect(page.getByRole('link',{name:/Community reports|Trust investigations|Analytics/})).toHaveCount(0);
            await page.getByRole('link',{name:item,exact:true}).click();
            await expect(page.locator('nav [aria-current]')).toHaveText(item);
            await expect(page.locator('nav [aria-current]')).toBeInViewport({ratio:1});
            await expect(page.getByRole('heading')).toHaveText(item);
            await page.evaluate(() => document.fonts.ready);
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);
            if(layout==='student') {
                await expect(page.locator('nav')).toHaveCSS('position',width<=900?'fixed':'static');
            }
            if ([390,1440].includes(width)) {
                await page.screenshot({path:'../qa/evidence/'+layout+'-'+width+'.png',fullPage:true});
            }
        }
    });
}
