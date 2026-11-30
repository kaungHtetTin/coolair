<?php
declare(strict_types=1);
putenv('DB_PATH=:memory:');
require dirname(__DIR__).'/bootstrap/app.php';
use Mini\Database as DB;
use App\Controllers\ApiController;
use App\Services\ProofImage;
foreach (glob(BASE_PATH.'/migrations/*.php') as $file) foreach ((require $file)['up'] as $sql) DB::connection()->exec($sql);
function proofCheck(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
function proofReject(callable $call,int $code=422): void { try {$call();} catch (RuntimeException $e) {proofCheck($e->getCode()===$code,'Unexpected error: '.$e->getMessage());return;}throw new RuntimeException('Request should be rejected.'); }
$office=DB::insert('users',['name'=>'Office','username'=>'office','password'=>'private','role'=>'superadmin']);
DB::insert('categories',['kind'=>'expense','name'=>'Materials']);DB::insert('methods',['name'=>'Cash']);
$_SESSION=['user_id'=>$office];$_SERVER['REQUEST_METHOD']='POST';
$method=new ReflectionMethod(ApiController::class,'dispatch');$controller=new ApiController;
$call=fn($action,$data)=>$method->invoke($controller,$action,$data);
$bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWZkAAAAASUVORK5CYII=');
$proof=['name'=>'receipt.png','data'=>'data:image/png;base64,'.base64_encode($bytes)];
proofCheck(ProofImage::decode($proof)['bytes']===$bytes,'Valid image accepted without increasing size.');
proofReject(fn()=>ProofImage::validate(str_repeat('x',250001)));
proofReject(fn()=>ProofImage::decode(['data'=>'data:image/jpeg;base64,'.base64_encode('not an image')]));
proofReject(fn()=>ProofImage::decode(['data'=>'data:image/svg+xml;base64,'.base64_encode('<svg/>')]));
proofReject(fn()=>ProofImage::decode(['data'=>'data:image/png;base64,'.str_repeat('a',334000)]));
$form=['kind'=>'expense','date'=>'2026-11-30','category'=>'Materials','amount'=>12000,'method'=>'Cash','description'=>'Parts receipt','request_key'=>bin2hex(random_bytes(16)),'proof'=>$proof];
$stored=null;
try {
    $saved=$call('save-ledger',$form);
    $attachment=DB::fetch("SELECT * FROM attachments WHERE kind='ledger' AND record_id=?",[$saved['id']]);
    proofCheck((bool)$attachment,'Image saved with ledger entry.');
    $stored=BASE_PATH.'/storage/uploads/'.$attachment['stored_name'];
    proofCheck(is_file($stored) && filesize($stored)<=250000 && file_get_contents($stored)===$bytes,'Stored proof is valid and within limit.');
    $call('save-ledger',$form);
    proofCheck(DB::fetchValue('SELECT COUNT(*) FROM ledger')===1 && DB::fetchValue('SELECT COUNT(*) FROM attachments')===1,'Retry does not duplicate entry or image.');
    $invalid=$form;$invalid['request_key']=bin2hex(random_bytes(16));$invalid['proof']['data']='data:image/png;base64,'.base64_encode(str_repeat('x',250001));
    proofReject(fn()=>$call('save-ledger',$invalid));
    proofCheck(DB::fetchValue('SELECT COUNT(*) FROM ledger')===1,'Invalid proof rolls back financial entry.');
    $files=$call('ledger-files',['id'=>$saved['id']]);
    proofCheck($files[0]['mime']==='image/png','Attachment MIME available for preview.');
    $optional=$form;unset($optional['proof']);$optional['request_key']=bin2hex(random_bytes(16));$call('save-ledger',$optional);
    proofCheck(DB::fetchValue('SELECT COUNT(*) FROM ledger')===2,'Proof remains optional.');
} finally { if ($stored && is_file($stored)) unlink($stored); }
echo "Passed proof-image checks: actual image type, 250 KB cap, atomic entry save, optional proof, preview metadata and duplicate-submit protection.\n";
