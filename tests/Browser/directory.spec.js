import {test, expect} from '@playwright/test';

if (process.env.OFFICIAL_DIRECTORY_ONLY === 'true') {
    for (const width of [320, 390, 768, 1440]) {
        test('Official directory '+width, async ({page}) => {
            await page.setViewportSize({width, height:900});
            const capture = async name => {
                await page.evaluate(() => document.fonts.ready);
                expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);
                await expect(page.locator('body')).not.toContainText(/DEMO|Tracker|Open now/i);
                await page.screenshot({path:'../qa/evidence/directory-'+name+'-'+width+'.png',fullPage:true});
            };
            await page.goto('/');
            await expect(page.locator('.directory-list article')).toHaveCount(3);
            await capture('home');
            await page.getByRole('navigation').getByRole('link',{name:'Explore'}).click();
            await expect(page.locator('.directory-list article')).toHaveCount(8);
            await capture('explore');
            if(width<=900){
                await page.locator('.mobile-types summary').press('Enter');
                await page.getByLabel('Provider type').selectOption({label:'Educational institution'});
                await capture('filters');
                await page.getByRole('button',{name:'Apply filters'}).click();
                await expect(page.locator('.mobile-types summary')).toContainText('1');
            } else await page.getByRole('link',{name:'Universities',exact:true}).click();
            await expect(page.locator('.directory-list article')).toHaveCount(2);
            await page.getByRole('searchbox').fill('Davao');
            await page.getByRole('button',{name:'Search',exact:true}).click();
            await expect(page.locator('.directory-list article')).toHaveCount(1);
            await page.getByRole('button',{name:'Visit official page'}).click();
            await expect(page.getByRole('dialog')).toContainText('www.addu.edu.ph');
            await capture('dialog');
            await page.getByRole('button',{name:'Cancel'}).click();
            await expect(page.getByRole('dialog')).toHaveCount(0);
            await page.getByRole('searchbox').fill('xyzxyz');
            await page.getByRole('button',{name:'Search',exact:true}).click();
            await expect(page.getByText('No matching provider pages')).toBeVisible();
            await page.getByRole('link',{name:'Browse all providers'}).click();
            await expect(page.locator('.directory-list article')).toHaveCount(8);
        });
    }
}
