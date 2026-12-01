<?php
declare(strict_types=1);
putenv('DB_PATH=:memory:');
require dirname(__DIR__).'/bootstrap/app.php';
use Mini\Database as DB;
use App\Services\Business as B;
use App\Services\Lookup;
use App\Controllers\ApiController;
foreach (glob(BASE_PATH.'/migrations/*.php') as $file) foreach ((require $file)['up'] as $sql) DB::connection()->exec($sql);
function roleCheck(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
function roleDenied(callable $call): void { try {$call();} catch (RuntimeException $e) {roleCheck($e->getCode()===403,'Expected permission denial: '.$e->getMessage());return;}throw new RuntimeException('Request should be denied.'); }
$users=[];
foreach (['superadmin','admin','office_staff','technician'] as $role) $users[$role]=DB::insert('users',['name'=>$role,'username'=>$role,'password'=>'private','role'=>$role]);
$customer=DB::insert('customers',['name'=>'Customer','created_by'=>$users['superadmin']]);
$job=DB::insert('jobs',['customer_id'=>$customer,'title'=>'Assigned job','assigned_to'=>$users['technician'],'created_by'=>$users['superadmin']]);
$service=DB::insert('catalog',['kind'=>'service','name'=>'Installation','price'=>50000]);
DB::insert('methods',['name'=>'Cash']);
foreach (['income','expense'] as $kind) DB::insert('categories',['kind'=>$kind,'name'=>'Other']);
$dispatch=new ReflectionMethod(ApiController::class,'dispatch');$controller=new ApiController;
$call=fn($action,$data=[])=>$dispatch->invoke($controller,$action,$data);
$_SERVER['REQUEST_METHOD']='POST';
$input=['job_id'=>$job,'service_id'=>$service,'date'=>'2026-12-01','lines'=>[['section'=>'General','description'=>'Work','unit'=>'Set','quantity'=>'1','rate'=>50000]]];
$save=fn($data)=>B::saveDocument($data+['request_key'=>bin2hex(random_bytes(16))]);
$issued=[];
foreach (['superadmin','admin','technician'] as $role) {
    $_SESSION=['user_id'=>$users[$role]];
    foreach (['quotation','preliminary','invoice'] as $type) {
        $d=$save($input+['type'=>$type]);
        $issued[$role][$type]=B::documentAction(['id'=>$d['id'],'action'=>'issue']);
        roleCheck($issued[$role][$type]['status']==='issued',"{$role} can prepare and issue {$type}.");
    }
}
$_SESSION=['user_id'=>$users['office_staff']];
$boot=$call('bootstrap');
roleCheck(count($boot['users'])===1 && $boot['catalog']===[] && $boot['rates']===[],'Office bootstrap excludes management data.');
roleCheck(!$call('customer',['id'=>$customer])['can_edit'],'Office customer details are read only.');
foreach (['quotation','preliminary','invoice'] as $type) {
    roleDenied(fn()=>$save($input+['type'=>$type]));
    roleDenied(fn()=>B::documentAction(['id'=>$issued['technician'][$type]['id'],'action'=>'issue']));
}
foreach (['reports','record-export','save-customer','save-job','save-user','user-signature','save-catalog','save-rate','save-service','delete-service','save-settings','save-category','save-method','reverse-payment','reverse-ledger'] as $action) roleDenied(fn()=>$call($action));
foreach (['users','catalog'] as $resource) roleDenied(fn()=>Lookup::search(['resource'=>$resource],B::user()));
$payment=$call('collect',['request_key'=>bin2hex(random_bytes(16)),'job_id'=>$job,'date'=>'2026-12-01','method'=>'Cash','amount'=>10000]);
$invoice=$issued['technician']['invoice'];
$call('allocate',['request_key'=>bin2hex(random_bytes(16)),'payment_id'=>$payment['id'],'document_id'=>$invoice['id'],'amount'=>10000]);
roleCheck(B::document($invoice['id'])['balance']===40000,'Office staff can allocate deposits.');
foreach (['income','expense'] as $kind) $call('save-ledger',['kind'=>$kind,'date'=>'2026-12-01','category'=>'Other','amount'=>1000,'method'=>'Cash','description'=>'Entry','request_key'=>bin2hex(random_bytes(16))]);
roleCheck($call('list',['resource'=>'ledger'])['total']===2,'Office staff can read finance entries.');
$_SESSION=['user_id'=>$users['admin']];
$added=$call('save-service',['name'=>'Maintenance'])['id'];
$call('save-service',['id'=>$added,'name'=>'Updated maintenance']);
$call('save-catalog',['id'=>$added,'kind'=>'service','name'=>'Updated maintenance','unit'=>'Job','price'=>65000,'active'=>1]);
$call('save-rate',['catalog_id'=>$added,'equipment_type'=>'Split','technology'=>'Inverter','hp'=>'1','price'=>65000]);
$call('save-settings',['company_name'=>'Company']);
$call('save-category',['kind'=>'expense','name'=>'Materials']);
$call('save-method',['name'=>'Bank','active'=>1]);
roleCheck($call('reports',['from'=>'2026-01-01','to'=>'2026-12-31'])['collections']===10000,'Admin can read company reports.');
foreach (['admin','office_staff','technician'] as $role) $call('save-user',['name'=>'New '.$role,'username'=>'new-'.$role,'role'=>$role,'active'=>1,'password'=>'Password123!']);
roleDenied(fn()=>$call('save-user',['name'=>'Escalation','username'=>'escalation','role'=>'superadmin','active'=>1,'password'=>'Password123!']));
roleDenied(fn()=>$call('save-user',['id'=>$users['superadmin'],'name'=>'Changed','username'=>'superadmin','role'=>'admin','active'=>1]));
roleDenied(fn()=>$call('save-user',['id'=>$users['technician'],'name'=>'Tech','username'=>'technician','role'=>'technician','active'=>0]));
roleDenied(fn()=>$call('save-catalog',['id'=>$added,'kind'=>'service','name'=>'Maintenance','unit'=>'Set','price'=>0,'active'=>0]));
roleDenied(fn()=>$call('save-method',['name'=>'Cash','active'=>0]));
roleDenied(fn()=>$call('save-job',['id'=>$job,'customer_id'=>$customer,'title'=>'Cancelled','status'=>'cancelled']));
foreach (['delete-service','reverse-payment','reverse-ledger'] as $action) roleDenied(fn()=>$call($action,['id'=>$added]));
roleDenied(fn()=>B::documentAction(['id'=>$invoice['id'],'action'=>'void','reason'=>'Remove']));
roleDenied(fn()=>$save($input+['type'=>'invoice','source_id'=>$invoice['id']]));
$converted=$save($input+['type'=>'preliminary','source_id'=>$issued['admin']['quotation']['id']]);
roleCheck(B::documentAction(['id'=>$converted['id'],'action'=>'issue'])['status']==='issued','Admin can convert documents to another type.');
$_SESSION=['user_id'=>$users['technician']];
foreach (['reports','collect','allocate','save-ledger','save-user','save-settings','save-catalog','save-service','reverse-payment','delete-service'] as $action) roleDenied(fn()=>$call($action));
roleDenied(fn()=>$save($input+['type'=>'quotation','source_id'=>$issued['technician']['quotation']['id']]));
roleDenied(fn()=>B::documentAction(['id'=>$invoice['id'],'action'=>'void','reason'=>'Remove']));
$_SESSION=['user_id'=>$users['superadmin']];
$replacement=$save($input+['type'=>'quotation','source_id'=>$issued['superadmin']['quotation']['id']]);
$_SESSION=['user_id'=>$users['admin']];
roleDenied(fn()=>B::documentAction(['id'=>$replacement['id'],'action'=>'issue']));
roleDenied(fn()=>$save($input+['type'=>'quotation','id'=>$replacement['id'],'version'=>$replacement['version']]));
$_SESSION=['user_id'=>$users['superadmin']];
roleCheck(B::documentAction(['id'=>$replacement['id'],'action'=>'issue'])['status']==='issued','Superadmin can issue replacements.');
$call('reverse-payment',['id'=>$payment['id'],'reason'=>'Correction']);
$call('reverse-ledger',['id'=>1,'reason'=>'Correction']);
B::documentAction(['id'=>$invoice['id'],'action'=>'void','reason'=>'Correction']);
$call('delete-service',['id'=>$added]);
roleCheck(DB::fetchValue('SELECT active FROM catalog WHERE id=?',[$added])===0,'Superadmin can remove services.');
roleDenied(fn()=>$call('save-user',['id'=>$users['superadmin'],'name'=>'Super','username'=>'superadmin','role'=>'admin','active'=>1]));
roleCheck(DB::fetchAll('PRAGMA foreign_key_check')===[],'References remain valid.');
echo "Passed four-role permissions: document/finance separation, Admin management, protected Superadmin accounts, destructive-action restrictions, conversions and replacements.\n";
