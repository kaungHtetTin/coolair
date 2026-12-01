import {chromium} from '@playwright/test';
import {spawn,execFileSync} from 'node:child_process';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import assert from 'node:assert/strict';

mkdirSync('tests/artifacts',{recursive:true});
const env={...process.env,SEED_SUPERADMIN:'false',DB_PATH:resolve(`tests/artifacts/role-access-${Date.now()}.sqlite`),APP_DEBUG:'false'};
execFileSync('php',['bin/console','migrate'],{env});
execFileSync('php',['bin/console','db:seed'],{env});
execFileSync('php',['tests/role-access-fixture.php'],{env});
const origin='http://localhost:8095/';
const server=spawn('php',['-S','localhost:8095','-t','public','public/router.php'],{env,stdio:'ignore'});
let browser;
try {
  for(let attempt=0;attempt<50;attempt++) {try{if((await fetch(origin+'api/session')).ok)break;}catch{}await new Promise(r=>setTimeout(r,100));}
  browser=await chromium.launch({headless:true,...(process.platform==='win32'?{channel:'msedge'}:{})});
  for(const role of ['superadmin','admin','office_staff','technician']) {
    const context=await browser.newContext({viewport:{width:1440,height:1000},reducedMotion:'reduce'}),page=await context.newPage(),errors=[];
    page.setDefaultTimeout(10000);page.on('pageerror',e=>errors.push(e.message));
    await page.goto(origin);
    await page.getByLabel('Username',{exact:true}).fill(role);
    await page.getByLabel('Password',{exact:true}).fill('RoleTest123!');
    await page.getByRole('button',{name:'Sign in',exact:true}).click();
    await page.getByRole('heading',{name:'Overview',exact:true}).waitFor();
    const nav=page.getByRole('navigation'),manager=['superadmin','admin'].includes(role),finance=role!=='technician';
    assert.equal(await nav.getByRole('button',{name:'Staff accounts',exact:true}).count(),manager?1:0);
    assert.equal(await nav.getByRole('button',{name:'Reports',exact:true}).count(),manager?1:0);
    assert.equal(await nav.getByRole('button',{name:'Collections',exact:true}).count(),finance?1:0);
    assert.equal(await nav.getByRole('button',{name:'Final invoices',exact:true}).count(),role==='office_staff'?0:1);
    if(manager) {
      await nav.getByRole('button',{name:'Staff accounts',exact:true}).click();
      await page.getByRole('heading',{name:'Roles & access',exact:true}).waitFor();
      await page.screenshot({path:`tests/artifacts/roles-${role}.png`,fullPage:true});
      await page.setViewportSize({width:390,height:844});
      assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Role summary fits mobile width');
      await page.screenshot({path:`tests/artifacts/roles-${role}-mobile.png`,fullPage:true});
      await page.setViewportSize({width:1440,height:1000});
      await page.getByRole('button',{name:'Add user',exact:true}).click();
      const dialog=page.getByRole('dialog');
      assert.deepEqual(await dialog.getByLabel('Access',{exact:true}).locator('option').evaluateAll(nodes=>nodes.map(n=>n.value).filter(Boolean)),role==='superadmin'?['superadmin','admin','office_staff','technician']:['admin','office_staff','technician']);
      await dialog.getByLabel('Access',{exact:true}).selectOption('admin');
      await dialog.getByText('All operations except delete, void, reverse, disable, archive, and document replacement. Superadmin accounts are protected.',{exact:true}).waitFor();
      await dialog.getByRole('button',{name:'Cancel',exact:true}).click();
      await nav.getByRole('button',{name:'Services',exact:true}).click();
      await page.getByRole('button',{name:'Add service',exact:true}).waitFor();
      await page.getByRole('button',{name:'Edit Installation Charges',exact:true}).waitFor();
      assert.equal(await page.getByRole('button',{name:'Delete Installation Charges',exact:true}).count(),role==='superadmin'?1:0);
    }
    await page.goto(origin+'#document/1');
    await page.getByRole('heading',{name:'QT-000001',exact:true}).waitFor();
    assert.equal(await page.getByRole('button',{name:'Create revision / replacement',exact:true}).count(),role==='superadmin'?1:0);
    assert.equal(await page.getByRole('button',{name:'Void document',exact:true}).count(),role==='superadmin'?1:0);
    assert.equal(await page.getByRole('button',{name:'Create preliminary invoice',exact:true}).count(),role==='office_staff'?0:1);
    if(role==='office_staff') {
      await page.goto(origin+'#new/invoice');
      await page.getByText('Access denied.',{exact:true}).waitFor();
      await page.goto(origin+'#customers');
      await page.getByRole('heading',{name:'Customers',exact:true}).waitFor();
      assert.equal(await page.getByRole('button',{name:'Add customer',exact:true}).count(),0);
      assert.equal(await page.getByRole('button',{name:'Edit Role test customer',exact:true}).count(),0);
      await nav.getByRole('button',{name:'Income & expenses',exact:true}).click();
      await page.getByRole('button',{name:'Add entry',exact:true}).click();
      await page.getByRole('dialog').getByLabel('Entry type',{exact:true}).selectOption('income');
      await page.getByRole('dialog').getByLabel('Amount (whole MMK)',{exact:true}).fill('2500');
      await page.getByRole('dialog').getByLabel('Description / payee',{exact:true}).fill('Office income permission check');
      await page.getByRole('dialog').getByRole('button',{name:'Save record',exact:true}).click();
      await page.getByRole('cell').filter({hasText:'Office income permission check'}).waitFor();
      assert.equal(await page.getByRole('button',{name:'Reverse',exact:true}).count(),0);
      await page.screenshot({path:'tests/artifacts/roles-office-finance.png',fullPage:true});
    }
    if(role==='technician') {
      await page.goto(origin+'#new/invoice');
      await page.getByRole('heading',{name:'New invoice',exact:true}).waitFor();
      await page.getByLabel('Rate (whole MMK)',{exact:true}).fill('12345');
      await page.getByRole('button',{name:'Add charge',exact:true}).click();
      assert.equal(await page.getByLabel('Rate (whole MMK)',{exact:true}).count(),2);
      await page.screenshot({path:'tests/artifacts/roles-technician.png',fullPage:true});
    }
    assert.deepEqual(errors,[],`${role} has no browser errors`);
    console.log(`PASS browser role: ${role}`);await context.close();
  }
  console.log('Passed four-role browser checks: role summary/assignment, navigation, protected actions, service management, office income entry, and technician document editor.');
} catch(error) {console.error(error);throw error;} finally {await browser?.close();server.kill();}
