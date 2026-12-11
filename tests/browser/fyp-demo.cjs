const assert=require('node:assert/strict');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.CHROMIUM_EXECUTABLE_PATH||'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
 try {
  const errors=[];
  for(const [role,email] of [['admin','admin@gmail.com'],['teacher','teacher@gmail.com'],['student','student@gmail.com']]){
   const context=await browser.newContext({viewport:{width:1440,height:1000}});const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));
   const base='http://127.0.0.1:8000';
   await page.goto(base+'/sign-in');await page.locator('#auth-email').fill(email);await page.locator('#auth-password').fill('12345678');await page.locator('button[type=submit]').first().click();await page.waitForURL('**/*-dashboard');
   assert((await page.locator('main').innerText()).length>200);
   if(role==='admin'){
    for(const tab of ['overview','rules','history']){assert.equal((await page.goto(base+'/admin/automation?tab='+tab)).status(),200);assert((await page.locator('main').innerText()).includes('FYP DEMO'));}
    await page.goto(base+'/admin/exams');await page.getByRole('link',{name:'View date sheet',exact:true}).first().click();assert(await page.locator('table').count());assert((await page.locator('main').innerText()).includes('FYP-'));
    for(const url of ['/admin/marks?tab=processing','/admin/reports?tab=analytics','/admin/duty-replacements'])assert.equal((await page.goto(base+url)).status(),200);
    console.log('PASS FYP administrator context, Automation tabs, date sheets, results, analytics and approvals');
   }else if(role==='teacher'){
    for(const url of ['/teacher/marks-entry','/teacher/invigilation-duties','/teacher/examination-schedule']){assert.equal((await page.goto(base+url)).status(),200);assert((await page.locator('main').innerText()).includes('FYP'));}
    assert.equal((await page.goto(base+'/admin/automation')).status(),403);console.log('PASS FYP teacher courses, marks, duties, schedule and permissions');
   }else{
    for(const url of ['/student/my-results','/student/seating-plan','/student/admit-card','/student/examination-schedule'])assert.equal((await page.goto(base+url)).status(),200);
    await page.goto(base+'/student/my-results');const text=await page.locator('main').innerText();assert(text.includes('GPA'));assert(text.includes('FYP'));
    await page.goto(base+'/student/admit-card');const links=page.locator('a[href^="/download/admit/"]');assert(await links.count());const pdf=await page.request.get(base+await links.first().getAttribute('href'));assert.equal(pdf.status(),200);assert((await pdf.body()).subarray(0,4).equals(Buffer.from('%PDF')));
    await page.setViewportSize({width:390,height:844});await page.goto(base+'/student/student-dashboard');assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+2),false);
    await page.setViewportSize({width:1440,height:1000});await page.goto(base+'/student/student-ai-assistant');await page.locator('[name=intent]').selectOption('results');await page.locator('[name=question]').fill('Summarize my published demonstration results.');await page.locator('[name=explain]').check();await page.getByRole('button',{name:'Retrieve and answer'}).click();await page.waitForURL('**/*conversation_id=*');assert(await page.locator('[data-provider-status=demo]').isVisible());
    console.log('PASS FYP student results, GPA/CGPA, seating, schedule, private PDF, mobile dashboard and explicitly labelled offline assistant');
   }
   await context.close();
  }
  assert.deepEqual(errors,[]);console.log('PASS no FYP browser JavaScript errors');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
