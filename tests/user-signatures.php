<?php
declare(strict_types=1);
putenv('DB_PATH=:memory:');
require dirname(__DIR__).'/bootstrap/app.php';
use Mini\Database as DB;
use App\Controllers\ApiController;
use App\Controllers\PrintController;
use App\Services\UserSignature;
foreach (glob(BASE_PATH.'/migrations/*.php') as $file) foreach ((require $file)['up'] as $sql) DB::connection()->exec($sql);
function signatureCheck(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function signatureReject(callable $call,int $code): void {try{$call();}catch(RuntimeException $error){signatureCheck($error->getCode()===$code,'Unexpected error: '.$error->getMessage());return;}throw new RuntimeException('Expected rejection.');}
$makeImage=function(int $red): string {$image=imagecreatetruecolor(160,60);imagesavealpha($image,true);$transparent=imagecolorallocatealpha($image,255,255,255,127);imagefill($image,0,0,$transparent);$ink=imagecolorallocate($image,$red,25,100);imageline($image,10,45,90,15,$ink);imageline($image,90,15,145,40,$ink);ob_start();imagepng($image);$bytes=ob_get_clean();return 'data:image/png;base64,'.base64_encode($bytes);};
$adminSignature=$makeImage(10);$techSignature=$makeImage(120);
$admin=DB::insert('users',['name'=>'Admin','username'=>'admin','password'=>'private','role'=>'superadmin']);
$technician=DB::insert('users',['name'=>'Technician','username'=>'tech','password'=>'private','role'=>'technician']);
$other=DB::insert('users',['name'=>'Other Technician','username'=>'other','password'=>'private','role'=>'technician']);
$office=DB::insert('users',['name'=>'Office','username'=>'office','password'=>'private','role'=>'office_staff']);
$customer=DB::insert('customers',['name'=>'Customer','created_by'=>$admin]);
$job=DB::insert('jobs',['customer_id'=>$customer,'title'=>'Installation','created_by'=>$admin,'assigned_to'=>$technician]);
$_SESSION=['user_id'=>$admin];$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_X_APP_LOCALE']='en';
$dispatch=new ReflectionMethod(ApiController::class,'dispatch');$controller=new ApiController;
$call=fn($action,$data=[])=>$dispatch->invoke($controller,$action,$data);
$save=function(int $id,string $role,string $name,?string $image=null) use($call) {$data=['id'=>$id,'name'=>$name,'username'=>$name,'role'=>$role,'active'=>1];if($image!==null)$data['signature_image']=$image;return $call('save-user',$data);};
$save($admin,'superadmin','admin',$adminSignature);$save($technician,'technician','tech',$techSignature);
signatureCheck($call('user-signature',['id'=>$admin])['signature_image']===$adminSignature,'Uploaded signature can be loaded for editing.');
$save($admin,'superadmin','admin');signatureCheck(DB::fetchValue('SELECT signature_image FROM users WHERE id=?',[$admin])===$adminSignature,'Omitted signature leaves it unchanged.');
$boot=$call('bootstrap');signatureCheck(array_column($boot['users'],'has_signature','id')[$admin]===1 && !str_contains(json_encode($boot),$adminSignature),'Bootstrap exposes signature status without full image data.');
signatureCheck(!str_contains(DB::fetchValue('SELECT group_concat(detail) FROM audit'),'data:image'),'Signature bytes are not exposed in history.');
signatureReject(fn()=>UserSignature::normalize('data:image/svg+xml;base64,PHN2Zy8+'),422);
signatureReject(fn()=>UserSignature::normalize('data:image/png;base64,'.base64_encode(str_repeat('x',250001))),422);
$_SESSION=['user_id'=>$office];signatureReject(fn()=>$save($admin,'superadmin','admin',$techSignature),403);signatureReject(fn()=>$call('user-signature',['id'=>$admin]),403);
signatureReject(fn()=>$save($technician,'technician','tech',$techSignature),403);
$_SESSION=['user_id'=>$technician];signatureReject(fn()=>$call('user-signature',['id'=>$admin]),403);signatureReject(fn()=>$save($technician,'technician','tech',$techSignature),403);
$_SESSION=['user_id'=>$admin];
$resolved=UserSignature::forInvoice(DB::fetch('SELECT * FROM jobs WHERE id=?',[$job]));signatureCheck($resolved['cashier']['src']===$adminSignature && $resolved['technician']['src']===$techSignature,'Correct Superadmin and assigned Technician selected.');
DB::update('jobs',$job,['assigned_to'=>$admin]);signatureCheck(UserSignature::forInvoice(DB::fetch('SELECT * FROM jobs WHERE id=?',[$job]))['technician']['src']===$adminSignature,'Assigned Superadmin can also sign as the job technician.');DB::update('jobs',$job,['assigned_to'=>$technician]);
DB::update('jobs',$job,['assigned_to'=>$other]);signatureCheck(UserSignature::forInvoice(DB::fetch('SELECT * FROM jobs WHERE id=?',[$job]))['technician']===null,'Never substitutes another technician signature.');DB::update('jobs',$job,['assigned_to'=>$technician]);
$printer=new PrintController;
foreach (['invoice','preliminary','quotation'] as $type) {
    $id=DB::insert('documents',['number'=>'SIGN-'.$type,'type'=>$type,'job_id'=>$job,'date'=>'2026-11-30','customer_snapshot'=>'{"name":"Customer","address":"Address","phone":"123"}','company_snapshot'=>'{}','request_key'=>bin2hex(random_bytes(16)),'created_by'=>$admin]);
    $_GET=[];ob_start();$printer->document((string)$id);$html=ob_get_clean();
    signatureCheck(substr_count($html,'class="digital-signature"')===2,'Digital signatures appear on all customer documents.');
    {preg_match('/<tr class="signature-images"><td[^>]*>(.*?)<\/td>/s',$html,$matches);signatureCheck(isset($matches[1]) && !str_contains($matches[1],'<img'),'Customer signature cell stays blank.');}
    $_GET=['format'=>'pdf'];ob_start();$printer->document((string)$id);$pdf=ob_get_clean();signatureCheck(str_starts_with($pdf,'%PDF-'),'Signed invoice PDF renders successfully.');
}
$payment=DB::insert('payments',['number'=>'RCPT-SIGN','job_id'=>$job,'date'=>'2026-12-02','amount'=>7500,'method'=>'Cash','request_key'=>bin2hex(random_bytes(16)),'created_by'=>$office]);
$_GET=[];ob_start();$printer->receipt((string)$payment);$receipt=ob_get_clean();
signatureCheck(substr_count($receipt,'class="digital-signature"')===2,'Payment receipts include both saved signatures, even when collected by office staff.');
signatureCheck(str_contains($receipt,$adminSignature) && str_contains($receipt,$techSignature),'Receipt uses the same saved cashier and assigned technician signatures as invoices.');
preg_match('/<tr class="signature-images"><td[^>]*>(.*?)<\/td>/s',$receipt,$matches);
signatureCheck(isset($matches[1]) && !str_contains($matches[1],'<img'),'Receipt customer signature cell stays blank.');
$_GET=['format'=>'pdf'];ob_start();$printer->receipt((string)$payment);$pdf=ob_get_clean();
signatureCheck(str_starts_with($pdf,'%PDF-') && preg_match_all('/\/Subtype\s*\/Image\b/',$pdf)>=3,'Receipt PDF embeds the signatures and letterhead.');
signatureCheck(preg_match_all('/\/Type\s*\/Page\b/',$pdf)===1,'A standard signed receipt fits one page.');
$save($technician,'technician','tech','');signatureCheck(UserSignature::forInvoice(DB::fetch('SELECT * FROM jobs WHERE id=?',[$job]))['technician']===null,'Signature removal leaves a blank signing space.');
$_GET=[];ob_start();$printer->receipt((string)$payment);$receipt=ob_get_clean();
signatureCheck(substr_count($receipt,'class="digital-signature"')===1,'A missing technician signature does not substitute another user on receipts.');
echo "Passed digital-signature checks: upload/preserve/remove, image limits, role permissions, private payloads/history, assigned technician, blank customer, documents and payment receipts in HTML and PDF.\n";
