import {spawn,execFileSync} from 'node:child_process';
import {request} from 'node:http';
import {resolve} from 'node:path';
import {mkdirSync} from 'node:fs';
import assert from 'node:assert/strict';

mkdirSync('tests/artifacts',{recursive:true});
const env={...process.env,DB_PATH:resolve(`tests/artifacts/remember-${Date.now()}.sqlite`),APP_ENV:'local',APP_URL:'',APP_DEBUG:'false',APP_REQUIRE_HTTPS:'false',SESSION_SECURE_COOKIE:'false',SESSION_NAME:'remember_test',SEED_SUPERADMIN:'true',SEED_SUPERADMIN_USERNAME:'admin',SEED_SUPERADMIN_PASSWORD:'RememberLogin123!'};
execFileSync('php',['bin/console','migrate'],{env});execFileSync('php',['bin/console','db:seed'],{env});
const server=spawn('php',['-S','127.0.0.1:8096','-t','public','public/router.php'],{env,stdio:['ignore','ignore','pipe']});let logs='';server.stderr.on('data',chunk=>logs+=chunk);
const browser=()=>({cookies:new Map(),csrf:''});
function http(client,action,data){return new Promise((resolve,reject)=>{
  const req=request({hostname:'127.0.0.1',port:8096,path:'/api/'+action,method:data?'POST':'GET',headers:{Cookie:[...client.cookies].map(([key,value])=>`${key}=${value}`).join('; '),'Content-Type':'application/json','X-CSRF-Token':client.csrf}},res=>{
    for(const cookie of res.headers['set-cookie']||[]){const pair=cookie.split(';')[0],at=pair.indexOf('='),key=pair.slice(0,at),value=pair.slice(at+1);if(!value||/max-age=0\b/i.test(cookie))client.cookies.delete(key);else client.cookies.set(key,value);}
    let body='';res.on('data',chunk=>body+=chunk);res.on('end',()=>{try{const json=JSON.parse(body);if(json.csrf)client.csrf=json.csrf;resolve({status:res.statusCode,body:json,headers:res.headers});}catch{reject(new Error(body+logs));}});
  });req.on('error',reject);req.end(data?JSON.stringify(data):undefined);
});}
const remembered=client=>[...client.cookies].find(([key])=>key.includes('_remember_'));
const reopen=client=>{const fresh=browser(),cookie=remembered(client);if(cookie)fresh.cookies.set(...cookie);return fresh;};
async function login(remember,password='RememberLogin123!',username='admin'){const client=browser();await http(client,'session');const response=await http(client,'login',{username,password,remember});assert.equal(response.status,200,JSON.stringify(response.body));return {client,response};}
function sql(code){return execFileSync('php',['-r',"require 'bootstrap/app.php';"+code],{env,encoding:'utf8'});}
try {
  let ready=false;for(let i=0;i<50;i++){try{await http(browser(),'session');ready=true;break;}catch{}await new Promise(resolve=>setTimeout(resolve,100));}assert(ready,logs);
  const ordinary=(await login(false)).client;assert(!remembered(ordinary));assert.equal((await http(reopen(ordinary),'session')).body.user,null,'Ordinary login ends with browser session');
  const {client,response}=await login(true);const original=remembered(client);assert(original,'Persistent cookie created');
  const header=response.headers['set-cookie'].find(cookie=>cookie.startsWith(original[0]+'=')&&!/max-age=0\b/i.test(cookie));assert(/httponly/i.test(header)&&/samesite=lax/i.test(header)&&/max-age=2592000/i.test(header),'Persistent cookie flags and 30-day lifetime');
  const stored=JSON.parse(sql("echo json_encode(Mini\\Database::fetch('SELECT * FROM remember_logins LIMIT 1'));"));const validator=decodeURIComponent(original[1]).split(':')[1];assert.notEqual(stored.token_hash,validator,'Only hashed validator is stored');
  const resumed=reopen(client);const restored=await http(resumed,'session');assert.equal(restored.body.user.username,'admin','Browser reopen restores login');assert.notEqual(remembered(resumed)[1],original[1],'Token rotates on restore');
  const replay=browser();replay.cookies.set(...original);assert.equal((await http(replay,'session')).body.user,null,'Old token cannot be replayed');
  const logoutReplay=reopen(resumed);assert.equal((await http(resumed,'logout',{})).status,200);assert(!remembered(resumed));assert.equal((await http(logoutReplay,'session')).body.user,null,'Logout revokes remembered token');
  const device1=(await login(true)).client,device2=(await login(true)).client;const old1=reopen(device1),old2=reopen(device2);
  assert.equal((await http(device1,'password',{current_password:'RememberLogin123!',password:'UpdatedRemember123!'})).status,200);
  assert.equal((await http(old1,'session')).body.user,null);assert.equal((await http(old2,'session')).body.user,null,'Password change revokes every remembered device');
  const expired=(await login(true,'UpdatedRemember123!')).client;sql('Mini\\Database::statement("UPDATE remember_logins SET expires_at=0");');assert.equal((await http(reopen(expired),'session')).body.user,null,'Expired token rejected');
  const admin=(await login(false,'UpdatedRemember123!')).client;
  const staff={name:'Technician',username:'tech',role:'technician',active:1,password:'TechnicianLogin123!'};const created=await http(admin,'save-user',staff);assert.equal(created.status,200);
  const technician=(await login(true,'TechnicianLogin123!','tech')).client;const savedTech=reopen(technician);assert.equal((await http(admin,'save-user',{...staff,id:created.body.id,active:0,password:''})).status,200);assert.equal((await http(savedTech,'session')).body.user,null,'Disabled account cannot restore login');
  const bad=browser();await http(bad,'session');assert.equal((await http(bad,'login',{username:'admin',password:'wrong',remember:true})).status,401);assert(!remembered(bad),'Incorrect credentials never receive a remembered token');
  const malformed=browser();malformed.cookies.set(original[0],'invalid-token');assert.equal((await http(malformed,'session')).body.user,null);
  console.log('Passed remember-login HTTP checks: opt-in, browser reopen, 30-day cookie flags, hashed/rotating tokens, replay/expiry rejection, logout, password changes, disabled accounts and invalid credentials.');
} finally {server.kill();}
