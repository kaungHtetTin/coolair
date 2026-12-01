import {chromium} from '@playwright/test';
import {spawn,execFileSync} from 'node:child_process';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import assert from 'node:assert/strict';

mkdirSync('tests/artifacts',{recursive:true});
const env={...process.env,SEED_SUPERADMIN:'false',DB_PATH:resolve(`tests/artifacts/role-access-report-${Date.now()}.sqlite`),APP_DEBUG:'false'};
execFileSync('php',['bin/console','migrate'],{env});
execFileSync('php',['bin/console','db:seed'],{env});
execFileSync('php',['tests/role-access-fixture.php'],{env});
const origin='http://localhost:8096/';
const server=spawn('php',['-S','localhost:8096','-t','public','public/router.php'],{env,stdio:'ignore'});
let browser;
try {
  for(let attempt=0;attempt<50;attempt++) {try{if((await fetch(origin+'api/session')).ok)break;}catch{}await new Promise(r=>setTimeout(r,100));}
  browser=await chromium.launch({headless:true,...(process.platform==='win32'?{channel:'msedge'}:{})});
  const context=await browser.newContext({viewport:{width:1440,height:1000},reducedMotion:'reduce'}),page=await context.newPage(),errors=[];
  page.setDefaultTimeout(10000);page.on('pageerror',error=>errors.push(error.message));
  await page.goto(origin);
  await page.getByLabel('Username',{exact:true}).fill('superadmin');
  await page.getByLabel('Password',{exact:true}).fill('RoleTest123!');
  await page.getByRole('button',{name:'Sign in',exact:true}).click();
  await page.getByRole('heading',{name:'Overview',exact:true}).waitFor();
  const session=await(await context.request.get(origin+'api/session')).json();
  const boot=await(await context.request.get(origin+'api/bootstrap')).json();
  const categories=boot.categories.filter(category=>category.kind==='expense').slice(0,2);
  const post=async(action,data)=>{
    const response=await context.request.post(origin+'api/'+action,{headers:{'X-CSRF-Token':session.csrf},data});
    assert.equal(response.status(),200,await response.text());return response.json();
  };
  for(const [category,amount] of [[categories[0].name,1000],[categories[0].name,2000],[categories[1].name,500]]) {
    await post('save-ledger',{request_key:crypto.randomUUID(),date:'2026-12-01',kind:'expense',category,amount,description:'Report chart fixture',method:'Cash'});
  }
  await post('collect',{request_key:crypto.randomUUID(),date:'2026-12-01',job_id:1,document_id:2,amount:2500,method:'Cash'});
  await page.getByRole('navigation').getByRole('button',{name:'Reports',exact:true}).click();
  await page.getByLabel('From',{exact:true}).fill('2026-12-01');
  await page.getByLabel('To',{exact:true}).fill('2026-12-31');
  const expense=page.getByRole('group',{name:'Expenses by category',exact:true});
  await expense.locator('li strong').filter({hasText:'3,000 MMK'}).waitFor();
  assert.deepEqual(await expense.locator('li strong').allTextContents(),['3,000 MMK','500 MMK']);
  assert.deepEqual(await expense.locator('.service-chart-bar').evaluateAll(nodes=>nodes.map(node=>node.style.width)),['100%','16.6667%']);
  await page.getByRole('group',{name:'Collections by service type',exact:true}).waitFor();
  for(const width of [1440,1024,768,760,390]) {
    await page.setViewportSize({width,height:1000});
    const layout=await page.locator('.report-charts').evaluate(node=>{
      const [service,expense]=[...node.children].map(panel=>panel.getBoundingClientRect());
      return {columns:getComputedStyle(node).gridTemplateColumns.split(' ').length,service:{x:service.x,y:service.y,bottom:service.bottom},expense:{x:expense.x,y:expense.y},fits:document.documentElement.scrollWidth<=innerWidth};
    });
    assert.equal(layout.columns,width>760?2:1,`${width}px column count`);
    assert(layout.fits,`${width}px report has no viewport overflow`);
    if(width>760)assert(Math.abs(layout.service.y-layout.expense.y)<1 && layout.expense.x>layout.service.x,'Charts sit side by side');
    else assert(Math.abs(layout.service.x-layout.expense.x)<1 && layout.expense.y>layout.service.bottom,'Charts stack vertically');
    if([1440,768,390].includes(width))await page.screenshot({path:`tests/artifacts/report-charts-${width}.png`,fullPage:true});
  }
  await page.setViewportSize({width:1440,height:1000});
  await page.getByLabel('From',{exact:true}).fill('2027-01-01');
  await page.getByLabel('To',{exact:true}).fill('2027-01-31');
  await page.getByText('No expenses in this period.',{exact:true}).waitFor();
  assert.deepEqual(errors,[],'No chart browser errors');
  console.log('Passed report charts: category totals, proportional bars, empty period, two columns at 768/1024/1440px, and one column at 390/760px.');
} finally {await browser?.close();server.kill();}
