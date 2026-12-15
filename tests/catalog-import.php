<?php
declare(strict_types=1);
putenv('DB_PATH=:memory:');
require dirname(__DIR__).'/bootstrap/app.php';
use App\Services\CatalogImport as Import;
use Mini\Database as DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;
foreach (glob(BASE_PATH.'/migrations/*.php') as $file) foreach ((require $file)['up'] as $sql) DB::connection()->exec($sql);
function checkImport(bool $ok,string $message): void {if (!$ok) throw new RuntimeException($message);}
function rejectImport(callable $call,int $code=422): void {try {$call();} catch (RuntimeException $e) {checkImport($e->getCode()===$code,$e->getMessage());return;}throw new RuntimeException('Expected rejection.');}
$admin=DB::insert('users',['name'=>'Admin','username'=>'admin','password'=>'unused','role'=>'admin']);
$_SESSION=['user_id'=>$admin];
$rows=[['name','kind','specification','unit','price'],['Copper pipe','material','1/4 inch','Ft','5000'],['Installation','service','ignored','Job','0'],[' installation ','service','','Set','100']];
$preview=Import::process($rows,'catalog');
checkImport($preview['ready']===2 && $preview['skipped']===1 && !$preview['errors'],'Preview and normalized service duplicate.');
checkImport(DB::fetchValue('SELECT COUNT(*) FROM catalog')===0,'Preview never writes.');
$bad=$rows;$bad[]=['Broken','equipment','','No','-1'];
$result=Import::process($bad,'catalog',true);
checkImport($result['errors'][0]['row']===5 && $result['imported']===0 && DB::fetchValue('SELECT COUNT(*) FROM catalog')===0,'Invalid row blocks entire import.');
checkImport(Import::process($rows,'catalog',true)['imported']===2,'Import inserts all valid rows.');
checkImport(DB::fetchValue("SELECT specification FROM catalog WHERE kind='service'")==='','Service specification stripped.');
checkImport(DB::fetchValue("SELECT COUNT(*) FROM audit WHERE entity='catalog'")===2,'Imported records audited.');
$retry=Import::process($rows,'catalog',true);
checkImport($retry['imported']===0 && $retry['skipped']===3,'Retry skips existing records.');
$id=DB::fetchValue("SELECT id FROM catalog WHERE kind='material'");DB::update('catalog',(int)$id,['active'=>0]);
checkImport(Import::process($rows,'catalog',true)['imported']===0,'Archived records remain archived.');
$services=Import::process([['name'],['Cleaning'],['']], 'services',true);
checkImport($services['imported']===1 && DB::fetchValue("SELECT kind FROM catalog WHERE name='Cleaning'")==='service','Name-only service template.');
checkImport(Import::process([['name','kind'],['Pipe','material']],'services',true)['errors'][0]['row']===2,'Services import rejects products.');
checkImport(Import::process([['name'],['=1+1']],'services',true)['errors'][0]['row']===2,'Formula rejected.');
checkImport(Import::process([['name'],["\xFF"]],'services',true)['errors'][0]['row']===2,'Invalid UTF-8 rejected.');
rejectImport(fn()=>Import::process([['name','name'],['A','B']],'catalog'));
rejectImport(fn()=>Import::process([['unknown'],['A']],'catalog'));
rejectImport(fn()=>Import::process([['name']],'catalog'));
rejectImport(fn()=>Import::process(array_fill(0,5002,['name']),'catalog'));
rejectImport(fn()=>Import::process([['name'],['Test']],'invalid'));
$temp=tempnam(sys_get_temp_dir(),'catalog-import');
try {
    foreach ([',',';',"\t"] as $delimiter) {
        file_put_contents($temp,"\xEF\xBB\xBFname{$delimiter}price\r\n\"Test, quoted\"{$delimiter}100\r\n");
        $parsed=Import::read($temp,'sample.csv');
        checkImport(Import::process($parsed,'catalog')['preview'][0]['name']==='Test, quoted','CSV delimiter and BOM supported.');
    }
    file_put_contents($temp,"name,price\nTest,0\n");
    rejectImport(fn()=>Import::read($temp,'sample.txt'));
    rejectImport(fn()=>Import::read($temp,'sample.xlsx'));
    foreach (['Xlsx'=>'xlsx','Xls'=>'xls'] as $format=>$extension) {
        $book=new Spreadsheet();$book->getActiveSheet()->fromArray([['name','kind','price'],['Excel product','equipment',45000]]);
        $book->createSheet()->fromArray([['name'],['Must be ignored']]);
        IOFactory::createWriter($book,$format)->save($temp);$book->disconnectWorksheets();
        $parsed=Import::read($temp,'sample.'.$extension);
        $result=Import::process($parsed,'catalog');
        checkImport($result['ready']===1 && $result['preview'][0]['price']===45000,'Excel first sheet and numeric price supported: '.$format);
    }
} finally {unlink($temp);}
$dispatch=new ReflectionMethod(App\Controllers\ApiController::class,'dispatch');$controller=new App\Controllers\ApiController;
$_SERVER['REQUEST_METHOD']='POST';
rejectImport(fn()=>$dispatch->invoke($controller,'import-catalog',['scope'=>'catalog','mode'=>'preview']));
foreach (['technician','office_staff'] as $role) {
    $id=DB::insert('users',['name'=>$role,'username'=>$role,'password'=>'unused','role'=>$role]);$_SESSION=['user_id'=>$id];
    rejectImport(fn()=>Import::process($rows,'catalog',true),403);
    rejectImport(fn()=>$dispatch->invoke($controller,'import-catalog',[]),403);
}
echo "Passed catalog import checks: Excel, CSV, preview, validation, atomic saves, duplicates, audit and permissions.\n";
