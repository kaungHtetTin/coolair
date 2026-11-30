<?php
declare(strict_types=1);
putenv('DB_PATH=:memory:');
require dirname(__DIR__).'/bootstrap/app.php';
use Mini\Database as DB;
use App\Controllers\PrintController;
foreach (glob(BASE_PATH.'/migrations/*.php') as $file) foreach ((require $file)['up'] as $sql) DB::connection()->exec($sql);
function printCheck(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
$office=DB::insert('users',['name'=>'Office','username'=>'office','password'=>'private','role'=>'superadmin']);
$customer=DB::insert('customers',['name'=>'Print Customer','created_by'=>$office]);
$job=DB::insert('jobs',['customer_id'=>$customer,'title'=>'Test installation','assigned_to'=>$office,'created_by'=>$office]);
$_SESSION=['user_id'=>$office];$_SERVER['HTTP_X_APP_LOCALE']='en';
$controller=new PrintController;
foreach (['preliminary','quotation','invoice'] as $type) {
    $id=DB::insert('documents',['number'=>'TEST-'.$type,'type'=>$type,'job_id'=>$job,'date'=>'2026-11-30','customer_snapshot'=>'{"name":"Print Customer","address":"Address","phone":"123"}','company_snapshot'=>'{}','title'=>'Installation','subtotal'=>1000,'total'=>1000,'request_key'=>bin2hex(random_bytes(16)),'created_by'=>$office]);
    DB::insert('document_lines',['document_id'=>$id,'description'=>'Installation work','unit'=>'Set','quantity'=>1000,'rate'=>1000,'amount'=>1000,'position'=>0]);
    $_GET=[];ob_start();$controller->document((string)$id);$html=ob_get_clean();
    printCheck(str_contains($html,'Print Customer') && str_contains($html,'Installation work'),'Document content preserved.');
    printCheck(str_contains($html,'<h2>Final Invoice</h2>')===false,'Final invoice heading is omitted.');
    if ($type==='quotation') printCheck(str_contains($html,'<h2>Quotation</h2>'),'Quotation heading preserved.');
    if ($type==='preliminary') printCheck(str_contains($html,'<h2>Preliminary Invoice</h2>'),'Preliminary invoice heading preserved.');
    printCheck(str_contains($html,'branding/letterhead.jpg')===($type!=='preliminary'),'Branding is omitted only for preliminary invoice HTML.');
    if ($type==='preliminary') printCheck(str_contains($html,'padding:12mm 12mm 15mm;'),'Unbranded page uses the available header space.');
    $_GET=['format'=>'pdf'];ob_start();$controller->document((string)$id);$pdf=ob_get_clean();
    printCheck(str_starts_with($pdf,'%PDF-'),'Valid PDF generated.');
    printCheck(str_contains($pdf,'/Subtype /Image')===($type!=='preliminary'),'Branding image is omitted only from preliminary invoice PDF.');
}
echo "Passed preliminary print checks: unbranded HTML/PDF, reduced margins, preserved content, and unchanged quotation/final-invoice letterheads.\n";
