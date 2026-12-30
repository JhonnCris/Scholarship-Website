import {audit} from './signed-audit.js';
import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';

test('Review evidence, confirm removal and verify public withdrawal',async ({page})=>{
    test.setTimeout(90000);
    const data=JSON.parse(execFileSync('php',['-d','display_errors=stderr','-d','extension=pdo_pgsql','tests/Browser/reviewer.php'],{
        env:{...process.env,APP_ENV:'testing',MAIL_MAILER:'array'},encoding:'utf8',windowsHide:true
    }));
    await page.goto('/');
    await expect(page.locator('.admin-return')).toHaveCount(0);
    await page.goto('/admin/login');
    for(const field of ['email','password','factor'])await page.locator('[name='+field+']').fill(data[field]);
    await page.getByRole('button',{name:'Sign in'}).click();
    await expect(page).toHaveURL(/\/admin$/);
    await page.getByRole('link',{name:'View site'}).click();
    const back = page.getByRole('link',{name:'Back to admin'});
    await expect(back).toBeVisible();
    await page.setViewportSize({width:320,height:760});
    await page.goto('/search');
    await expect(back).toBeInViewport();
    await expect(page.getByRole('link',{name:'Profile',exact:true})).toHaveCount(0);
    await back.click();
    await expect(page).toHaveURL(/\/admin$/);
    await page.setViewportSize({width:1280,height:900});
    await page.getByText('Operations').click();
    await expect(page.getByText('Visible scholarships')).toBeVisible();
    await page.setViewportSize({width:390,height:844});
    await audit(page,'operations-390');
    await page.screenshot({path:'../qa/evidence/operations-390.png',fullPage:true});
    await page.setViewportSize({width:1280,height:900});
    await audit(page,'operations-'+page.viewportSize().width);
            await page.screenshot({path:'../qa/evidence/operations-1280.png'});
    await page.goto('/admin');
    await page.getByText('Trusted sources').click();
    await expect(page.getByRole('heading',{name:'Trusted sources'})).toBeVisible();
    await audit(page,'sources-'+page.viewportSize().width);
            await page.screenshot({path:'../qa/evidence/sources-1280.png',fullPage:true});
    await page.getByText('Collection activity').click();
    await expect(page.getByText(/Stored evidence processing only/)).toBeVisible();
    await audit(page,'collection-'+page.viewportSize().width);
            await page.screenshot({path:'../qa/evidence/collection-1280.png',fullPage:true});
    await page.goto('/admin');
    await page.getByText('Scholarship verification').click();
    await page.getByRole('link',{name:'Published'}).click();
    await page.locator('a[href$="/admin/reviews/'+data.revision+'"]').click();
    await expect(page.getByText('Synthetic test evidence')).toBeVisible();
    for(const width of [360,390,768,1024,1366,1440,1920]){
        await page.setViewportSize({width,height:900});
        await audit(page,'review-'+width);
        await page.screenshot({path:'../qa/evidence/review-'+width+'.png',fullPage:true});
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();
    }
    const choice=page.locator('[name=action]');
    const trigger=page.getByRole('button',{name:'Review decision'});
    for(const action of ['suspend','quarantine','unpublish','remove','correct']){
        await choice.selectOption(action);
        await trigger.press('Enter');
        await expect(page.getByRole('dialog')).toHaveAccessibleName('Confirm decision');
        await page.getByRole('button',{name:'Cancel',exact:true}).click();
        await expect(trigger).toBeFocused();
        await expect(choice).toHaveValue(action);
    }
    await choice.selectOption('remove');
    await page.locator('[name=reason]').selectOption('unsafe');
    await page.locator('[name=notes]').fill('Synthetic test evidence only');
    await page.getByRole('button',{name:'Review decision'}).click();
    await page.getByRole('button',{name:'Confirm decision'}).click();
    await expect(page.getByRole('dialog')).toContainText('Decision recorded');
    expect((await page.goto('/scholarships/'+data.slug)).status()).toBe(404);
    await page.goto('/admin');
    await page.getByRole('button',{name:'Sign out',exact:true}).click();
    await page.getByRole('dialog').getByRole('button',{name:'Sign out'}).click();
    await page.goto('/admin');
    await expect(page).toHaveURL(/login/);
});
