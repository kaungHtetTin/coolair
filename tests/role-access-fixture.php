<?php
declare(strict_types=1);
$path=str_replace('\\','/',(string)getenv('DB_PATH'));
if (!str_contains($path,'/tests/artifacts/role-access-')) throw new RuntimeException('An isolated role test database is required.');
require dirname(__DIR__).'/bootstrap/app.php';
use Mini\Database as DB;
use App\Services\Business as B;
$users=[];
foreach (['superadmin','admin','office_staff','technician'] as $role) $users[$role]=DB::insert('users',['name'=>ucfirst($role),'username'=>$role,'password'=>password_hash('RoleTest123!',PASSWORD_DEFAULT),'role'=>$role]);
$_SESSION=['user_id'=>$users['superadmin']];
$customer=DB::insert('customers',['name'=>'Role test customer','created_by'=>$users['superadmin']]);
$job=DB::insert('jobs',['customer_id'=>$customer,'title'=>'Role test job','created_by'=>$users['superadmin'],'assigned_to'=>$users['technician']]);
foreach (['quotation','invoice'] as $type) {
    $d=B::saveDocument(['type'=>$type,'job_id'=>$job,'date'=>'2026-12-01','request_key'=>bin2hex(random_bytes(16)),'lines'=>[['section'=>'General','description'=>'Service','unit'=>'Set','quantity'=>'1','rate'=>50000]]]);
    B::documentAction(['id'=>$d['id'],'action'=>'issue']);
}
