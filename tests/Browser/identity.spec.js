import {audit} from './signed-audit.js';
import {test,expect} from '@playwright/test';
import {randomBytes} from 'node:crypto';
import {readFile,rm} from 'node:fs/promises';

test('Browser privacy signals suppress visitor reporting across reloads', async ({page}) => {
    const beacons = [];
    page.on('request', request => {
        if (new URL(request.url()).pathname === '/visitor-presence') beacons.push(request.method());
    });
    for (const signal of ['Sec-GPC','DNT']) {
        await page.setExtraHTTPHeaders({[signal]:'1'});
        await page.goto('/privacy-notice');
        await expect(page.getByText(/Global Privacy Control/)).toBeVisible();
        await expect(page.locator('meta[name=visitor-presence]')).toHaveCount(0);
        await page.reload();
        await expect(page.locator('meta[name=visitor-presence]')).toHaveCount(0);
    }
    expect(beacons).toEqual([]);
});

for (const width of [390,1440]) {
    test('Verified account lifecycle '+width, async ({browser,page})=>{
        test.setTimeout(180000);
        const email='browser-'+randomBytes(16).toString('hex')+'@example.test';
        const file='storage/framework/testing/'+email;
        const password=randomBytes(18).toString('hex');
        const other=await browser.newPage();
        const external = new Set();
        for (const context of [page.context(), other.context()]) {
            await context.route('**/*', route => {
                const url = new URL(route.request().url());
                if (url.origin === 'http://127.0.0.1:8123') return route.continue();
                external.add(url.origin);
                return route.abort();
            });
        }
        const checkPrivacy = async () => {
            const response = await page.reload();
            expect(response.headers()['cache-control']).toContain('no-store');
            expect(response.headers()['referrer-policy']).toBe('no-referrer');
            const state = await page.context().storageState({indexedDB:true});
            expect(state.origins.map(o => o.origin)).toEqual([]);
            expect(await page.evaluate(() => sessionStorage.length)).toBe(0);
            const sessions = state.cookies.filter(c => c.name !== 'XSRF-TOKEN');
            expect(sessions.map(c => c.domain)).toEqual(['127.0.0.1']);
            expect(sessions[0].httpOnly).toBe(true);
            expect(['Lax','Strict']).toContain(sessions[0].sameSite);
            expect([...external]).toEqual([]);
        };
        const mail=async()=>{
            const link=await readFile(file,'utf8');
            await rm(file);
            expect(new URL(link).origin).toBe('http://127.0.0.1:8123');
            return link;
        };
        const login=async(p,pw,retry=true,resume=false)=>{
            if(resume){
                await p.goto('/scholarships/browser-science');
                await p.getByRole('button',{name:'Save',exact:true}).click();
                await p.getByRole('dialog').getByRole('link',{name:'Sign in'}).click();
            }else await p.goto('/login');
            await p.locator('[name=email]').fill(email);
            await p.locator('[name=password]').fill(pw);
            const response=p.waitForResponse(r=>r.request().method()==='POST' && new URL(r.url()).pathname==='/login');
            await p.getByRole('button',{name:'Sign in'}).click();
            const submission=await response;
            // The full suite shares one loopback IP. Honor the real server throttle.
            if (submission.status()===429 && retry) {
                const seconds=Number(submission.headers()['retry-after']);
                expect(seconds).toBeGreaterThan(0);
                expect(seconds).toBeLessThanOrEqual(60);
                await new Promise(resolve=>setTimeout(resolve,(seconds+1)*1000));
                return login(p,pw,false,resume);
            }
            await expect(p).toHaveURL(resume?/\/scholarships\/browser-science$/:/\/profile$/);
        };
        try {
            await page.setViewportSize({width,height:900});
            await page.goto('/register');
            await checkPrivacy();
            for (const [field,value] of Object.entries({first_name:'Test',last_name:'Student',email}))
                await page.locator('[name='+field+']').fill(value);
            await page.locator('[name=adult]').check();
            await page.getByRole('button',{name:'Continue'}).click();
            for (const [field,value] of Object.entries({password,password_confirmation:password}))
                await page.locator('[name='+field+']').fill(value);
            await page.locator('[name=terms]').check();
            await page.getByRole('button',{name:'Create account'}).click();
            await expect(page).toHaveURL(/\/email\/verify$/);
            await page.screenshot({path:'../qa/evidence/verify-'+width+'.png'});
            await mail();
            await page.getByRole('button',{name:'Resend email'}).click();
            await expect(page.getByText(/Verification email requested/)).toBeVisible();
            await page.goto('/profile');
            await expect(page).toHaveURL(/\/email\/verify$/);
            await page.goto(await mail());
            await expect(page).toHaveURL(/\/study$/);
            await audit(page,'study-'+page.viewportSize().width);
            await page.screenshot({path:'../qa/evidence/study-'+width+'.png',fullPage:true});
            await page.getByText('Skip for now').click();
            await expect(page).toHaveURL(/\/profile$/);
            await checkPrivacy();
            await page.locator('[data-dialog=logout]').click();
            const logout = page.locator('#logout');
            await expect(logout.getByRole('button',{name:'Cancel'})).toBeFocused();
            await page.screenshot({path:'../qa/evidence/logout-'+width+'.png'});
            await logout.getByRole('button',{name:'Cancel'}).click();
            await expect(page.locator('[data-dialog=logout]')).toBeFocused();
            await page.goto('/study');
            await expect(page.getByRole('navigation',{name:'Main'}).getByRole('link',{name:'Tracker'})).toBeVisible();
            await page.locator('[name=academic_program]').selectOption('__other__');
            await expect(page.locator('[name=other_program]')).toBeVisible();
            await page.locator('[name=academic_program]').selectOption('Information Technology');
            await expect(page.locator('[name=other_program]')).toBeHidden();
            await page.locator('[name=year_level]').selectOption('3');
            await expect(page.locator('[name=region_id]')).toContainText('Davao Region (XI)');
            await expect(page.locator('[name=study_consent]')).not.toBeChecked();
            await page.locator('[name=study_consent]').check();
            await page.getByText('Save and continue').click();
            await expect(page.getByText('Third year')).toBeVisible();
            await expect(page.getByText('Information Technology (BSIT)')).toBeVisible();
            await checkPrivacy();
            await expect(page.getByRole('navigation',{name:'Main'}).getByRole('link',{name:'Explore'})).toBeVisible();
            await page.screenshot({path:'../qa/evidence/study-summary-'+width+'.png',fullPage:true});
            const link=page.getByRole('link',{name:'Recommended scholarships'});
            await link.evaluate(el=>el.addEventListener('click',event=>event.preventDefault(),{once:true}));
            await link.click();
            await expect(page.locator('[data-progress]')).toHaveText('Loading recommendations…');
            await link.click();
            await expect(page.getByRole('heading',{name:'Explore scholarships'})).toBeVisible();
            await expect(page.getByText('Insufficient information').first()).toBeVisible();
            await expect(page.getByText(/Add your education level/)).toBeVisible();
            for(const w of width===390?[390,768]:[1440]){
                await page.setViewportSize({width:w,height:900});
                await page.evaluate(()=>document.fonts.ready);
                expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();
                await page.screenshot({path:'../qa/evidence/recommendations-'+w+'.png',fullPage:true});
            }
            await page.setViewportSize({width,height:900});
            await page.goto('/profile');
            await page.goto('/privacy');
            await audit(page,'privacy-'+width);
            await page.getByLabel('Confirm password to download').fill(password);
            const downloading=page.waitForEvent('download');
            await page.getByRole('button',{name:'Download my data'}).click();
            const fileDownload=await downloading;
            const exported=await readFile(await fileDownload.path(),'utf8');
            expect(exported.includes(email)&&!exported.includes(password)).toBe(true);
            await fileDownload.delete();
            await page.getByText('Request account deletion',{exact:true}).click();
            await page.getByLabel('Current password').fill(password);
            await page.locator('#privacy [name=confirm]').check();
            await page.getByRole('button',{name:'Confirm',exact:true}).click();
            await expect(page.getByRole('dialog')).toContainText('Account deletion requested');
            await page.getByText('Done',{exact:true}).click();
            await page.getByText('Cancel request',{exact:true}).click();
            await page.getByLabel('Current password').fill(password);
            await page.locator('#privacy [name=confirm]').check();
            await page.getByRole('button',{name:'Confirm',exact:true}).click();
            await expect(page.getByRole('dialog')).toContainText('Request cancelled');
            await page.goto('/scholarships/browser-science');
            if(process.env.PUBLIC_SAFETY_EMAIL==='report@example.test'){
                await expect(page.locator('a[href^="mailto:report@example.test"]')).toBeVisible();
            }else await expect(page.locator('a[href^="mailto:"]')).toHaveCount(0);
            await page.getByRole('button',{name:'Save',exact:true}).click();
            await expect(page.locator('#feedback')).toHaveText('Scholarship saved.');
            await page.screenshot({path:'../qa/evidence/toast-'+width+'.png'});
            await page.getByRole('link',{name:'Saved',exact:true}).click();
            await audit(page,'saved-'+page.viewportSize().width);
            await page.screenshot({path:'../qa/evidence/saved-'+width+'.png',fullPage:true});
            await page.getByText('Add to tracker').click();
            await expect(page.locator('#feedback')).toHaveText('Added to your personal tracker.');
            await page.getByText('View tracker').click();
            await page.evaluate(()=>window.sameDocument=true);
            const modal=page.locator('dialog[open]');
            await page.locator('.progress-link').click();
            await modal.getByText('Proof of enrollment',{exact:true}).click();
            await expect(modal.locator('.task-check').first()).toHaveAttribute('aria-pressed','true');
            await modal.getByLabel('New requirement').fill('Request official transcript');
            await modal.getByText('Add requirement').click();
            await expect(modal.getByText('Request official transcript',{exact:true})).toBeVisible();
            await audit(page,'checklist-'+width);
            await page.screenshot({path:'../qa/evidence/checklist-'+width+'.png'});
            await modal.getByText('Done',{exact:true}).click();
            await page.getByRole('button',{name:'Add personal scholarship'}).click();
            await expect(modal.getByLabel('Scholarship name')).toBeFocused();
            await expect(modal.getByRole('heading')).toBeInViewport();
            await page.screenshot({path:'../qa/evidence/personal-'+width+'.png'});
            await modal.getByLabel('Scholarship name').fill('Outside scholarship · test only');
            await modal.getByLabel('Provider').fill('Example school');
            await modal.getByLabel('Personal notes').fill('Request documents from registrar');
            await modal.getByText('Add to tracker').click();
            await expect(page.locator('#feedback')).toHaveText('Private scholarship added.');
            const personal = page.locator('tr').filter({hasText:'Outside scholarship'});
            await personal.getByRole('button',{name:'Edit',exact:true}).click();
            await modal.getByLabel('Application status').selectOption('preparing');
            await modal.getByText('Save changes').click();
            await expect(page.locator('#feedback')).toHaveText('Application saved.');
            await expect(personal.locator('td[data-col=Status]')).toHaveText('Preparing requirements');
            const toast = await page.locator('#feedback').boundingBox();
            for (const edit of await page.getByRole('button',{name:'Edit',exact:true}).all()) {
                const box = await edit.boundingBox();
                expect(toast.x + toast.width <= box.x || box.x + box.width <= toast.x ||
                    toast.y + toast.height <= box.y || box.y + box.height <= toast.y).toBe(true);
            }
            await audit(page,'tracker-'+width);
            await page.screenshot({path:'../qa/evidence/tracker-'+width+'.png',fullPage:true});
            await page.getByRole('button',{name:/Remove Outside scholarship/}).click();
            await modal.getByText('Remove',{exact:true}).click();
            await expect(page.locator('#feedback')).toHaveText('Removed from tracker.');
            expect(await page.evaluate(()=>window.sameDocument)).toBe(true);
            await page.reload();
            await expect(page.locator('.progress-link')).toContainText('1 of 2');
            await page.getByRole('link',{name:/^Notifications/}).click();
            await expect(page.getByText(/No notifications here/)).toBeVisible();
            await page.goto('/search?q=STEM&sort=deadline');
            await expect(page.getByRole('button',{name:'Save search'})).toHaveCount(0);
            await expect(page.getByLabel('Search scholarships')).toHaveValue('STEM');
            await page.goto('/saved');
            await expect(page.getByRole('link',{name:'Open checklist'})).toHaveCount(0);
            await expect(page.getByRole('button',{name:'Track application'})).toHaveCount(0);
            await page.getByRole('button',{name:'Saved',exact:true}).click();
            await page.getByRole('button',{name:'Remove',exact:true}).click();
            await expect(page.getByText(/No saved scholarships yet/)).toBeVisible();
            await page.goto('/profile');
            await expect(page.getByText('Notification preferences')).toHaveCount(0);
            await audit(page,'profile-'+page.viewportSize().width);
            await login(other,password,true,true);
            await other.getByRole('button',{name:'Save',exact:true}).click();
            await expect(other.getByRole('button',{name:'Saved',exact:true})).toBeVisible();
            await other.goto('/saved');
            await expect(other.locator('a[href$="/scholarships/browser-science"]')).toBeVisible();
            await page.goto('/profile');
            await page.getByText('Manage sessions').click();
            await page.locator('details [name=current_password]').fill(password);
            await page.getByText('Sign out other sessions').click();
            await expect(page.getByText('Other sessions signed out.')).toBeVisible();
            await other.goto('/profile');
            await expect(other).toHaveURL(/\/login$/);
            await other.goto('/forgot-password');
            await other.locator('[name=email]').fill(email);
            await other.getByText('Send reset link').click();
            await expect(other.getByRole('dialog')).toBeVisible();
            await other.goto(await mail());
            const next=randomBytes(18).toString('hex');
            for(const field of ['password','password_confirmation']) await other.locator('[name='+field+']').fill(next);
            await other.getByText('Update password').click();
            await expect(other).toHaveURL(/\/login$/);
            await page.goto('/profile');
            await expect(page).toHaveURL(/\/login$/);
            await login(page,next);
            await page.goto('/study');
            await expect(page.locator('[name=academic_program]')).toHaveValue('Information Technology');
            const stale = await page.context().newPage();
            await stale.goto('/study');
            await stale.locator('[name=study_consent]').check();
            await page.goto('/privacy');
            await audit(page,'privacy-consent-'+width);
            await page.screenshot({path:'../qa/evidence/privacy-consent-'+width+'.png',fullPage:true});
            await page.getByRole('button',{name:'Withdraw and remove study details'}).click();
            await expect(page.getByRole('status').filter({hasText:'Study details removed'})).toBeVisible();
            await stale.getByText('Save and continue').click();
            await expect(stale.locator('body')).toContainText('409');
            await stale.close();
            await page.goto('/search?matches=1');
            await expect(page.getByText(/Personalized matching is off/)).toBeVisible();
            await checkPrivacy();
            await expect(page.getByText(/Personalized matching is off/)).toBeVisible();
            if(process.env.STUDENT_ERASURE_ENABLED==='true'){
                await page.goto('/privacy');
                await page.getByText('Request account deletion',{exact:true}).click();
                await page.getByRole('dialog').locator('[name=current_password]').fill(next);
                await page.locator('#privacy [name=confirm]').check();
                await page.getByRole('button',{name:'Confirm',exact:true}).click();
                await page.getByRole('dialog').getByText('Done').click();
                await page.getByText('Permanently erase account',{exact:true}).click();
                await page.getByLabel('Password to erase').fill(next);
                await page.locator('[name=final_consent]').check();
                await page.getByText('Erase my account permanently').click();
                await expect(page).toHaveURL(/\/login$/);
                await page.goto('/profile');
                await expect(page).toHaveURL(/\/login$/);
            }
            expect([...external]).toEqual([]);
        } finally {
            await other.close();
            await rm(file,{force:true});
        }
    });
}
