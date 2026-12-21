import {test,expect} from '@playwright/test';

for (const width of [390,1440]) {
    test('Catalog and filters '+width, async({page})=>{
        await page.setViewportSize({width,height:900});
        const capture=async name=>{
            if(name!=='filters'){
                await expect(page.getByRole('main')).toHaveCount(1);
                await expect(page.getByRole('main').getByRole('heading',{level:1})).toBeVisible();
            }
            await page.evaluate(()=>document.fonts.ready);
            expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBe(width);
            await page.screenshot({path:'../qa/evidence/'+name+'-'+width+'.png',fullPage:true});
        };
        await page.goto('/');
        await expect(page.getByText('Latest opportunities')).toBeVisible();
        await capture('home');
        await expect(page.getByRole('heading',{level:1})).toContainText('Find a scholarship');
        await expect(page.locator('.campus img')).toHaveJSProperty('complete',true);
        await page.getByRole('navigation').getByRole('link',{name:'Open now'}).click();
        await expect(page.getByRole('heading',{name:'Open scholarships'})).toBeVisible();
        if(width===390)await page.getByRole('button',{name:'Filters',exact:true}).click();
        await expect(page.getByRole('checkbox',{name:'Open',exact:true})).toBeChecked();
        if(width===390)await page.keyboard.press('Escape');
        await expect(page.locator('.listing-type').first()).toContainText('Open');
        await expect(page.locator('.listing-type').filter({hasNotText:'Open'})).toHaveCount(0);
        await capture('open');
        await page.goto('/');
        await page.getByLabel('Search scholarships').fill('STEM');
        await page.getByLabel('Search scholarships').press('Enter');
        await expect(page.getByText('Search results')).toBeVisible();
        if(width===390){
            const trigger=page.getByRole('button',{name:'Filters',exact:true});
            for(let step=0;step<35 && !await trigger.evaluate(el=>el===document.activeElement);step++) await page.keyboard.press('Tab');
            await expect(trigger).toBeFocused();
            await page.keyboard.press('Enter');
            await expect(page.getByRole('dialog')).toBeVisible();
            expect(await page.evaluate(()=>!!document.activeElement.closest('dialog'))).toBeTruthy();
            await page.keyboard.press('Escape');
            await expect(trigger).toBeFocused();
            await page.keyboard.press('Space');
            await expect(page.getByRole('dialog')).toBeVisible();
            await capture('filters');
            await page.locator('summary').filter({hasText:'Application status'}).click();
            await page.getByLabel('Upcoming',{exact:true}).check();
            await page.getByRole('button',{name:'Cancel'}).click();
            await trigger.click();
            await expect(page.getByLabel('Upcoming',{exact:true})).not.toBeChecked();
        }
        await page.locator('summary').filter({hasText:'Education level'}).click();
        await page.getByLabel('Undergraduate',{exact:true}).check();
        await page.locator('summary').filter({hasText:'Location'}).click();
        await page.getByLabel('Find a region').fill('davao');
        await page.getByLabel('Davao Region').check();
        await expect(page.getByRole('button',{name:'Apply filters'})).toBeInViewport();
        await page.getByText('Apply filters').click();
        await expect(page).toHaveURL(/regions/);
        await capture('results');
        await page.getByText('View details').first().click();
        await expect(page.getByText('Automatically verified',{exact:false})).toBeVisible();
        await capture('details');
        const source=page.locator('.source-panel');
        expect((await source.locator('.source-check').boundingBox()).width).toBeCloseTo((await source.locator('h2').boundingBox()).width,0);
        const save=page.getByRole('button',{name:'Save',exact:true});
        await expect(save.locator('.icon')).toHaveCSS('color','rgb(255, 255, 255)');
        await page.getByText('Back to scholarships').click();
        await expect(page).toHaveURL(/regions/);
        await page.getByLabel('Search scholarships').fill('No matching test record');
        await page.getByLabel('Search scholarships').press('Enter');
        await expect(page.getByText('No matching scholarships')).toBeVisible();
        await page.getByText('Clear filters').click();
        await expect(page).toHaveURL(/\/search$/);
    });
}
