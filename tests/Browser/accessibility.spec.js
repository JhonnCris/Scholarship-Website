import { test, expect } from '@playwright/test';
import { createRequire } from 'node:module';
import { writeFileSync } from 'node:fs';
const axe = createRequire(import.meta.url)('axe-core');
test('Public accessibility checks', async ({page}) => {
    test.setTimeout(90000);
    const results = {};
    for (const path of ['/', '/search', '/scholarships/browser-science', '/login', '/register', '/terms', '/privacy-notice', '/search?status[]=open&sort=deadline', '/admin/login']) {
        expect((await page.goto(path)).status()).toBe(200);
        await page.evaluate(() => document.fonts.ready);
        await page.evaluate(axe.source);
        results[path] = await page.evaluate(async () => {
            const report = await window.axe.run(document, {runOnly:{type:'tag', values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}});
            return report.violations.map(({id,nodes})=>({id,targets:nodes.map(n=>n.target),example:nodes[0].failureSummary}));
        });
    }
    writeFileSync('../qa/evidence/axe.json',JSON.stringify(results,null,2));
    expect(Object.values(results).flat()).toEqual([]);
});
