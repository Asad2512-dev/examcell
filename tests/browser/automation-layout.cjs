const assert=require('node:assert/strict');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.CHROMIUM_EXECUTABLE_PATH||'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
 try{
  const page=await browser.newPage({viewport:{width:1440,height:1100}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.goto('http://localhost:8000/sign-in');await page.locator('#auth-email').fill('admin@gmail.com');await page.locator('#auth-password').fill('12345678');await page.locator('button[type=submit]').first().click();await page.waitForURL('**/*-dashboard');
  await page.goto('http://localhost:8000/admin/automation');
  assert.equal(await page.locator('.automation-stat').count(),4);
  assert.equal(await page.locator('.automation-deadlines').getAttribute('open'),null);
  assert(await page.locator('.automation-activity .badge').filter({hasText:'Completed'}).count());
  assert.equal(await page.locator('.automation-activity .badge').filter({hasText:'Draft'}).count(),0);
  const stat=await page.locator('.automation-stat').first().boundingBox();const value=await page.locator('.automation-stat strong').first().boundingBox();assert(value.x-stat.x>=16);
  await page.screenshot({path:'/tmp/examcell-automation-desktop.png',fullPage:true});
  for(const width of [1440,1024,390]){
   await page.setViewportSize({width,height:1000});
   if(width<=768) await page.waitForFunction(()=>parseFloat(getComputedStyle(document.querySelector('.app-main')).marginLeft)===0);
   if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)) console.log(await page.evaluate(()=>[...document.querySelectorAll('body *')].filter(e=>e.getBoundingClientRect().right>innerWidth+1&&e.getBoundingClientRect().width>0).map(e=>({tag:e.tagName,cls:e.className,right:e.getBoundingClientRect().right,width:e.getBoundingClientRect().width})).slice(0,12)));
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Page overflow at '+width);
   await page.locator('.automation-deadlines > summary').click();await page.locator('.automation-paper > summary').first().click();
   const label=await page.locator('.automation-paper > summary small').first().innerText();assert(label.includes('5-A'));
   assert(await page.locator('.automation-paper-body').first().getByRole('button',{name:'Enable deadline lock'}).isVisible());
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Expanded deadline overflow at '+width);
   await page.locator('.automation-paper > summary').first().click();
   await page.locator('.automation-deadlines > summary').click();
   console.log('PASS Automation layout and expandable deadline controls at '+width+'px');
  }
  await page.goto('http://localhost:8000/admin/automation');
  await page.evaluate(()=>{document.documentElement.style.scrollBehavior='auto';document.activeElement?.blur();window.scrollTo({top:0,behavior:'instant'})});
  await page.waitForFunction(()=>scrollY===0 && document.querySelector('.skip-link').getBoundingClientRect().bottom<0);
  await page.screenshot({path:'/tmp/examcell-automation-mobile.png',fullPage:true});
  await page.goto('http://localhost:8000/admin/automation?tab=rules');await page.getByRole('button',{name:'Settings',exact:true}).first().click();assert(await page.locator('dialog[open]').isVisible());await page.keyboard.press('Escape');
  await page.goto('http://localhost:8000/admin/automation?tab=history');assert.equal(await page.locator('main .badge').filter({hasText:'Draft'}).count(),0);
  assert.deepEqual(errors,[]);console.log('PASS rule modal, truthful history statuses and no JavaScript errors');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
