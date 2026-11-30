<?php
declare(strict_types=1);
putenv('DB_PATH=:memory:');
require dirname(__DIR__).'/bootstrap/app.php';
use Mini\Database as DB;
foreach (glob(BASE_PATH.'/migrations/*.php') as $file) {
    if (basename($file)==='007_user_roles.php') break;
    foreach ((require $file)['up'] as $sql) DB::connection()->exec($sql);
}
$admin=DB::insert('users',['name'=>'Admin','username'=>'admin','password'=>'preserved-hash','role'=>'office']);
$staff=DB::insert('users',['name'=>'Staff','username'=>'staff','password'=>'staff-hash','role'=>'staff','active'=>0]);
$customer=DB::insert('customers',['name'=>'Customer','created_by'=>$admin]);
$job=DB::insert('jobs',['customer_id'=>$customer,'title'=>'Job','created_by'=>$admin,'assigned_to'=>$staff]);
DB::insert('audit',['user_id'=>$admin,'action'=>'test','entity'=>'user','entity_id'=>$staff]);
$definition=require BASE_PATH.'/migrations/007_user_roles.php';
DB::connection()->exec('PRAGMA foreign_keys = OFF');
try { DB::transaction(function($pdo) use($definition) {foreach($definition['up'] as $sql)$pdo->exec($sql);if(DB::fetchAll('PRAGMA foreign_key_check'))throw new RuntimeException('Broken references.');}); }
finally {DB::connection()->exec('PRAGMA foreign_keys = ON');}
if (DB::fetchValue('SELECT role FROM users WHERE id=?',[$admin])!=='superadmin' || DB::fetchValue('SELECT role FROM users WHERE id=?',[$staff])!=='technician') throw new RuntimeException('Roles were not migrated.');
if (DB::fetchValue('SELECT password FROM users WHERE id=?',[$admin])!=='preserved-hash' || DB::fetchValue('SELECT active FROM users WHERE id=?',[$staff])!==0) throw new RuntimeException('Account data changed.');
if (DB::fetchAll('PRAGMA foreign_key_check') || DB::fetchValue('SELECT assigned_to FROM jobs WHERE id=?',[$job])!==$staff || DB::fetchValue('PRAGMA foreign_keys')!==1) throw new RuntimeException('Account references changed.');
DB::insert('users',['name'=>'Office staff','username'=>'office','password'=>'private','role'=>'office_staff']);
echo "Passed populated role migration: account IDs/passwords/status, legacy-role mapping, job/customer/audit references and foreign-key enforcement.\n";
