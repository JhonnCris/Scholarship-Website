import {chromium} from '@playwright/test';
import {createCanvas} from '@napi-rs/canvas';
import QRCode from 'qrcode';
import {writeFile} from 'node:fs/promises';
import {loadImage} from '@napi-rs/canvas';

const fields=['Title: Science Scholarship','Program ID: SCIENCE','Cycle: 2030','Description: Local test grant','Deadline: 2030-07-15','Eligibility: Students','Requirement: Transcript'];
const canvas=createCanvas(1400,800),ctx=canvas.getContext('2d');
ctx.fillStyle='white';ctx.fillRect(0,0,1400,800);
ctx.font='48px Arial';ctx.fillStyle='black';
fields.forEach((line,i)=>ctx.fillText(line,55,90+i*90));
ctx.drawImage(await loadImage(await QRCode.toBuffer('https://provider.example.test/grant',{width:360})),980,350);
const dir='storage/framework/';
await writeFile(dir+'poster.png',canvas.toBuffer('image/png'));
const browser=await chromium.launch({channel:'chrome'});
try{
const page=await browser.newPage();
await page.setContent('<body style="font:24px Arial">'+fields.join('<br>')+'</body>');
await page.pdf({path:dir+'text.pdf'});
await page.setContent('<img width="740" src="'+canvas.toDataURL('image/png')+'">');
await page.pdf({path:dir+'scan.pdf'});
}finally{await browser.close()}
