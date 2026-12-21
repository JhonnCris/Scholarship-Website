import {test,expect} from '@playwright/test';
import {audit} from './signed-audit.js';

for(const width of [360,390,768,1024,1366,1920]){
    test('Rendered discovery and keyboard '+width,async({page})=>{
        test.setTimeout(90000);
        const failures=[];
        page.on('pageerror',e=>failures.push(e.name));
        await page.setViewportSize({width,height:900});
        await page.goto('/search?q=STEM&sort=deadline');
        await audit(page,'search-'+width);
        await page.screenshot({path:'../qa/evidence/search-'+width+'.png',fullPage:true});
        await page.getByText('View details').first().click();
        await audit(page,'listing-'+width);
        const save=page.getByRole('button',{name:'Save',exact:true});
        await save.press('Enter');
        const dialog=page.getByRole('dialog');
        await expect(dialog).toBeVisible();
        await expect(dialog).toHaveAccessibleName(/.+/);
        for(let i=0;i<5;i++){
            await page.keyboard.press('Tab');
            expect(await page.evaluate(()=>!!document.activeElement.closest('dialog')||document.activeElement===document.body)).toBeTruthy();
        }
        await page.keyboard.press('Escape');
        await expect(save).toBeFocused();
        await expect(page.locator('a[href^="mailto:"]')).toHaveCount(process.env.PUBLIC_SAFETY_EMAIL==='report@example.test'?1:0);
        expect(await page.evaluate(async()=> (await navigator.serviceWorker.getRegistrations()).length)).toBe(0);
        if(width===1366){
            await page.evaluate(()=>document.documentElement.style.fontSize='200%');
            await audit(page,'listing-text-200');
            await page.setViewportSize({width:683,height:450});
            await page.reload();
            await audit(page,'listing-reflow');
        }
        expect(failures).toEqual([]);
    });
}
