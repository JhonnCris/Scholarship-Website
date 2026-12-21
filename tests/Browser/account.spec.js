import {audit} from './signed-audit.js';
import { test, expect } from '@playwright/test';

for (const width of [390,1440]) {
    test('Guest account forms at '+width, async ({ page }) => {
        await page.setViewportSize({width,height:900});
        await page.goto('/login');
        for (const [path,heading] of [['login','Sign in'],['register','Create account'],['forgot-password','Reset password']]) {
            await expect(page.getByRole('heading',{name:heading})).toBeVisible();
            await page.evaluate(() => document.fonts.ready);
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);
            await page.screenshot({path:'../qa/evidence/'+path+'-'+width+'.png',fullPage:true});
            const submit=page.locator('main form button[type=submit]:visible, [data-next]:visible').first();
            expect((await submit.boundingBox()).width).toBeCloseTo((await page.getByLabel('Email address').boundingBox()).width,0);
            if (path==='login') await page.getByRole('link',{name:'Create account'}).click();
            if (path==='register') {
                await page.getByLabel('First name').fill('Test');
                await page.getByLabel('Last name').fill('Reader');
                await page.getByLabel('Email address').fill('reader@example.test');
                await page.locator('[name=adult]').check();
            await page.getByRole('button',{name:'Continue'}).click();
                await page.screenshot({path:'../qa/evidence/security-'+width+'.png',fullPage:true});
                for(const name of ['Terms and Conditions','Privacy Notice']){
                    const password = 'temporary example only';
                    await page.locator('#password').fill(password);
                    await page.locator('[name=password_confirmation]').fill(password);
                    await page.locator('[name=terms]').check();
                    const link = page.getByRole('link',{name,exact:true});
                    await link.press('Enter');
                    const notice = page.getByRole('dialog',{name});
                    await expect(notice).toBeVisible();
                    const id = 'legal-'+name.split(' ')[0]+'-'+width;
                    await audit(page,id);
                    await page.screenshot({path:'../qa/evidence/'+id+'.png'});
                    await notice.getByRole('region').press('End');
                    if (name.startsWith('Terms')) await page.keyboard.press('Escape');
                    else await notice.getByText('Back to registration').press('Enter');
                    await expect(link).toBeFocused();
                    await expect(page.locator('#password')).toHaveValue(password);
                    await expect(page.locator('[name=password_confirmation]')).toHaveValue(password);
                    await expect(page.locator('[name=email]')).toHaveValue('reader@example.test');
                    await expect(page.locator('[name=last_name]')).toHaveValue('Reader');
                    await expect(page.locator('[name=terms]')).toBeChecked();
                    expect(await page.evaluate(()=>JSON.stringify([localStorage,sessionStorage]))).not.toContain(password);
                    await page.locator('[name=terms]').uncheck();
                }
                await page.getByRole('button',{name:'Edit details'}).click();
                await expect(page.getByLabel('First name')).toHaveValue('Test');
                await page.locator('[name=adult]').check();
            await page.getByRole('button',{name:'Continue'}).click();
                await expect(page.locator('[name=terms]')).not.toBeChecked();
                await page.getByRole('link',{name:'Sign in',exact:true}).click();
                await page.getByRole('link',{name:'Forgot password?'}).click();
            }
        }
        await page.getByRole('link',{name:'Back to sign in'}).click();
        await page.getByLabel('Email address').fill('absent@example.test');
        await page.getByLabel('Password',{exact:true}).fill('invalid passphrase');
        await page.getByRole('button',{name:'Sign in'}).click();
        await expect(page.getByRole('alert')).toContainText('Unable to sign in');
    });
}


test('Admin sign-in requires a second factor', async ({page}) => {
    await page.setViewportSize({width:1440,height:800});
    await page.goto('/admin/login');
    await expect(page.getByRole('heading',{name:'Admin sign-in'})).toBeVisible();
    await expect(page.getByLabel('Authenticator or recovery code')).toHaveJSProperty('required',true);
    await page.screenshot({path:'../qa/evidence/staff-login-1440.png'});
    await page.setViewportSize({width:320,height:720});
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
    await page.getByLabel('Email address').fill('no-staff@example.test');
    await page.getByLabel('Password',{exact:true}).fill('invalid passphrase');
    await page.getByLabel('Authenticator or recovery code').fill('000000');
    await page.getByRole('button',{name:'Sign in'}).click();
    await expect(page.getByRole('alert')).toContainText('Unable to verify');
});
