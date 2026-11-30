<?php
declare(strict_types=1);
putenv('DB_PATH=:memory:');
require dirname(__DIR__).'/bootstrap/app.php';
use Mini\Database as DB;
use App\Controllers\ApiController;
use App\Services\Lookup;
use App\Services\Business as B;
foreach (glob(BASE_PATH.'/migrations/*.php') as $file) foreach ((require $file)['up'] as $sql) DB::connection()->exec($sql);
function serviceCheck(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
function serviceReject(callable $call,int $code): void { try {$call();} catch (RuntimeException $e) { serviceCheck($e->getCode()===$code,'Unexpected error: '.$e->getMessage());return; } throw new RuntimeException('Request should be rejected.'); }
$office=DB::insert('users',['name'=>'Office','username'=>'office','password'=>'private','role'=>'superadmin']);
$staff=DB::insert('users',['name'=>'Staff','username'=>'staff','password'=>'private','role'=>'technician']);
$_SESSION=['user_id'=>$office];$_SERVER['REQUEST_METHOD']='POST';
$method=new ReflectionMethod(ApiController::class,'dispatch');$controller=new ApiController;
$call=fn($action,$data)=>$method->invoke($controller,$action,$data);
$id=$call('save-service',['name'=>'Installation'])['id'];
serviceCheck(DB::fetchValue('SELECT kind FROM catalog WHERE id=?',[$id])==='service','Service created as catalog service.');
$call('save-catalog',['id'=>$id,'kind'=>'service','name'=>'Installation','specification'=>'Unwanted pricing notes','unit'=>'Set','price'=>0,'active'=>1]);
serviceCheck(DB::fetchValue('SELECT specification FROM catalog WHERE id=?',[$id])==='','Service descriptions cannot be added through catalog editing.');
$options=Lookup::search(['resource'=>'catalog','kind'=>'service'],['id'=>$office,'role'=>'superadmin']);
serviceCheck($options['rows'][0]['description']==='' && $options['rows'][0]['selectedLabel']==='Installation','Service selectors show only service names.');
$rate=DB::insert('service_rates',['catalog_id'=>$id,'equipment_type'=>'Split (wall mounted)','technology'=>'Inverter','hp'=>'1','price'=>55000]);
$call('save-service',['id'=>$id,'name'=>'Updated installation','price'=>999999]);
serviceCheck(DB::fetchValue('SELECT name FROM catalog WHERE id=?',[$id])==='Updated installation','Name updated.');
serviceCheck(DB::fetchValue('SELECT price FROM service_rates WHERE id=?',[$rate])===55000,'Name edits preserve equipment pricing.');
$customer=DB::insert('customers',['name'=>'Customer','created_by'=>$office]);
$job=DB::insert('jobs',['customer_id'=>$customer,'title'=>'Installation','assigned_to'=>$office,'created_by'=>$office]);
$documentInput=['job_id'=>$job,'date'=>'2026-11-30','service_id'=>$id,'title'=>'Untrusted title','lines'=>[['section'=>'General','description'=>'Work','quantity'=>'1','unit'=>'Set','rate'=>55000]]];
foreach (['quotation','preliminary','invoice'] as $type) {
    $document=B::saveDocument($documentInput+['type'=>$type,'request_key'=>bin2hex(random_bytes(16))]);
    serviceCheck($document['service_id']===$id && $document['title']==='Updated installation','All document types save the chosen service name.');
}
$quote=B::saveDocument($documentInput+['type'=>'quotation','request_key'=>bin2hex(random_bytes(16))]);
B::documentAction(['id'=>$quote['id'],'action'=>'issue']);
$call('save-service',['id'=>$id,'name'=>'Renamed service']);
$converted=B::saveDocument($documentInput+['type'=>'invoice','source_id'=>$quote['id'],'request_key'=>bin2hex(random_bytes(16))]);
serviceCheck($converted['title']==='Updated installation','Conversion preserves the source service snapshot.');
serviceReject(fn()=>B::saveDocument(array_replace($documentInput,['type'=>'invoice','request_key'=>bin2hex(random_bytes(16)),'service_id'=>''])),422);
serviceReject(fn()=>$call('save-service',['name'=>'   ']),422);
$material=DB::insert('catalog',['kind'=>'material','name'=>'Pipe']);
serviceReject(fn()=>B::saveDocument(array_replace($documentInput,['type'=>'invoice','request_key'=>bin2hex(random_bytes(16)),'service_id'=>$material])),422);
serviceReject(fn()=>$call('delete-service',['id'=>$material]),404);
$_SESSION=['user_id'=>$staff];
serviceReject(fn()=>$call('save-service',['name'=>'Forbidden']),403);
serviceReject(fn()=>$call('delete-service',['id'=>$id]),403);
$_SESSION=['user_id'=>$office];
$call('delete-service',['id'=>$id]);
serviceCheck(DB::fetchValue('SELECT active FROM catalog WHERE id=?',[$id])===0,'Deleted service removed from active records.');
serviceCheck(DB::fetchValue('SELECT price FROM service_rates WHERE id=?',[$rate])===55000,'Removal preserves pricing references.');
serviceReject(fn()=>B::saveDocument($documentInput+['type'=>'invoice','request_key'=>bin2hex(random_bytes(16))]),422);
$edited=B::saveDocument($documentInput+['type'=>'invoice','id'=>$converted['id'],'version'=>$converted['version'],'request_key'=>$converted['request_key']]);
serviceCheck($edited['title']==='Updated installation','Existing drafts retain deleted services and historical names.');
serviceCheck(B::document($quote['id'])['title']==='Updated installation','Issued documents retain their saved service.');
serviceCheck(Lookup::search(['resource'=>'catalog','kind'=>'service'],['id'=>$office,'role'=>'superadmin'])['total']===0,'Deleted service excluded from new selections.');
serviceCheck(DB::fetchValue("SELECT COUNT(*) FROM audit WHERE entity='catalog' AND entity_id=?",[$id])===5,'CRUD actions audited.');
serviceCheck(DB::fetchValue('PRAGMA integrity_check')==='ok','Database remains valid.');
echo "Passed service CRUD checks: create, rename, validation, office permissions, deletion, pricing preservation, lookups, and audit.\n";
