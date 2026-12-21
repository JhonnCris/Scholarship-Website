import {createRequire} from 'node:module';
import {writeFileSync} from 'node:fs';
import {expect} from '@playwright/test';
const axe=createRequire(import.meta.url)('axe-core');
export async function audit(page,name){
    await page.emulateMedia({reducedMotion:'reduce'});
    await page.evaluate(()=>document.fonts.ready);
    if(!await page.evaluate(()=>!!window.axe))await page.evaluate(axe.source);
    const result=await page.evaluate(async()=>{
        const {violations}=await window.axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}});
        return {overflow:document.documentElement.scrollWidth>innerWidth,issues:violations.map(v=>({id:v.id,targets:v.nodes.map(n=>n.target),summary:v.nodes[0].failureSummary}))};
    });
    writeFileSync('../qa/evidence/audit-'+name+'.json',JSON.stringify(result,null,2));
    expect.soft(result,name).toEqual({overflow:false,issues:[]});
}
