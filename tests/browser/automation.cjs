const assert = require('node:assert/strict');
const path = require('node:path');
const {spawn} = require('node:child_process');
const {chromium} = require('playwright');
assert((process.env.DB_DATABASE || '').endsWith('_test'), 'Use dedicated _test database and browser fixtures.');
const root = path.resolve(__dirname, '../..');
const server = spawn(process.env.PHP_BINARY || 'php', ['-S', '127.0.0.1:8012', path.join(root, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], {cwd:path.join(root,'public'), env:{...process.env, EXAMCELL_QUICK_ROLE_LOGIN:'false'}, stdio:'ignore'});
let browser;
(async () => {
    browser = await chromium.launch({headless:true, ...(process.env.CHROMIUM_EXECUTABLE_PATH ? {executablePath:process.env.CHROMIUM_EXECUTABLE_PATH} : {})});
    const page = await browser.newPage({viewport:{width:1365,height:1000}});
    const errors=[]; page.on('pageerror', e => errors.push(e.message));
    const base='http://127.0.0.1:8012';
    for(let i=0;i<30;i++){try{await page.goto(base+'/sign-in');break;}catch{await new Promise(r=>setTimeout(r,100));}}
    async function login(role){await page.goto(base+'/sign-in');await page.locator('#auth-email').fill(role==='student'?'one@example.test':role+'@example.test');await page.locator('#auth-password').fill('TestPassword2026!');await page.locator('button[type=submit]').first().click();await page.waitForURL('**/*-dashboard');}
    await login('admin');
    await page.goto(base+'/admin/automation');
    assert.equal(await page.getByRole('heading',{name:'Automation',exact:true}).count(),1);
    if(await page.getByRole('button',{name:'Add examination rules'}).count()) await page.getByRole('button',{name:'Add examination rules'}).click();
    await page.goto(base+'/admin/automation?tab=rules');
    const settings=page.getByRole('button',{name:'Settings',exact:true}).first();await settings.click();
    assert(await page.locator('dialog[open]').isVisible());
    await page.keyboard.press('Escape');assert.equal(await page.locator('dialog[open]').count(),0);
    await page.goto(base+'/admin/automation?tab=history');assert(await page.getByRole('columnheader',{name:'Status',exact:true}).isVisible());
    await page.setViewportSize({width:390,height:844});await page.goto(base+'/admin/automation');
    assert(await page.getByRole('heading',{name:'Current examination progress'}).isVisible());
    console.log('PASS administrator Automation tabs, keyboard modal and mobile overview');
    for(const role of ['teacher','student']){
        const context=await browser.newContext();const p=await context.newPage();
        await p.goto(base+'/sign-in');await p.locator('#auth-email').fill(role==='student'?'one@example.test':role+'@example.test');await p.locator('#auth-password').fill('TestPassword2026!');await p.locator('button[type=submit]').first().click();await p.waitForURL('**/*-dashboard');
        const res=await p.goto(base+'/admin/automation');assert.equal(res.status(),403);
        const target=role==='teacher'?'/teacher/marks-entry':'/student/my-results';assert.equal((await p.goto(base+target)).status(),200);
        await context.close();console.log('PASS '+role+' workflow and Automation access restriction');
    }
    assert.deepEqual(errors,[]);console.log('PASS no browser JavaScript errors');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(async()=>{if(browser)await browser.close();server.kill();});
